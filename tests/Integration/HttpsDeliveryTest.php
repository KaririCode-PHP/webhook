<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Integration;

use DateTimeImmutable;
use KaririCode\Webhook\Core\Delivery\Deadline;
use KaririCode\Webhook\Core\Delivery\Dispatcher;
use KaririCode\Webhook\Core\Delivery\Endpoint;
use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Core\Delivery\HttpStream;
use KaririCode\Webhook\Core\Delivery\Outcome;
use KaririCode\Webhook\Core\Delivery\RetrySchedule;
use KaririCode\Webhook\Core\Delivery\StreamSender;
use KaririCode\Webhook\Core\Delivery\WebhookRequest;
use KaririCode\Webhook\Core\Delivery\WebhookResponse;
use KaririCode\Webhook\Core\Network\AddressPolicy;
use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\ConnectionLostException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\MalformedResponseException;
use KaririCode\Webhook\Exception\ResponseTooLargeException;
use KaririCode\Webhook\Exception\TlsFailedException;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Tests\Support\FixedClock;
use KaririCode\Webhook\Tests\Support\HttpsServerProcess;
use KaririCode\Webhook\Tests\Support\StaticResolver;
use KaririCode\Webhook\Tests\Support\TestCertificate;
use KaririCode\Webhook\Verifier;
use KaririCode\Webhook\WebhookMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * StreamSender against a PHP HTTPS server in a child process, with a
 * self-signed certificate for localhost that the sender trusts as its CA
 * file. Loopback is allowed by the policy, as only tests should.
 */
#[CoversClass(StreamSender::class)]
#[CoversClass(HttpStream::class)]
#[CoversClass(Deadline::class)]
final class HttpsDeliveryTest extends TestCase
{
    private static string $directory;

    private static TestCertificate $certificate;

    private ?HttpsServerProcess $server = null;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/kariricode-webhook-' . bin2hex(random_bytes(4));
        mkdir(self::$directory);
        self::$certificate = TestCertificate::forLocalhost(self::$directory);
    }

    public static function tearDownAfterClass(): void
    {
        array_map(unlink(...), glob(self::$directory . '/*') ?: []);
        rmdir(self::$directory);
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
    }

    #[Test]
    public function postsTheRequestOverVerifiedTlsAndReadsTheStatus(): void
    {
        $server = $this->serve('status:200');
        $request = new WebhookRequest(self::url($server, '/hooks?tenant=7'), ['webhook-id' => 'msg_1', 'content-type' => 'application/json'], '{"a":1}');

        $response = self::sender()->send($request);
        $received = $server->transcript();

        self::assertEquals(new WebhookResponse(200), $response);
        self::assertSame([
            'POST /hooks?tenant=7 HTTP/1.1',
            'Host: localhost:' . $server->port,
            'webhook-id: msg_1',
            'content-type: application/json',
            'Content-Length: 7',
            'Connection: close',
        ], $received['head']);
        self::assertSame('{"a":1}', $received['body']);
    }

    #[Test]
    public function aDispatchedWebhookVerifiesOnTheEndpoint(): void
    {
        $server = $this->serve('status:204');
        $secret = Secret::generate();
        $clock = new FixedClock(new DateTimeImmutable());
        $message = WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1', 'note' => str_repeat('ação ', 20_000)], $clock->now());

        $result = new Dispatcher(self::sender(), new RetrySchedule(jitterPercent: 0), $clock)->deliver($message, new Endpoint(self::url($server, '/in'), $secret));
        $received = $server->transcript();
        $headers = [];

        foreach (array_slice($received['head'], 1) as $line) {
            [$name, $value] = explode(': ', $line, 2);
            $headers[$name] = $value;
        }

        self::assertSame(Outcome::Delivered, $result->outcome);
        self::assertSame(204, $result->status);
        self::assertSame($message->payload, $received['body']);
        self::assertSame($message->id, new Verifier([$secret], $clock)->verify($received['body'], $headers)->message()->id);
    }

    /** @return iterable<string, array{string, WebhookResponse}> */
    public static function answers(): iterable
    {
        yield 'gone' => ['status:410', new WebhookResponse(410)];
        yield 'too many requests, with Retry-After' => ['status:429', new WebhookResponse(429, '120')];
        yield 'a server error' => ['status:500', new WebhookResponse(500)];
        yield 'a redirect, not followed' => ['status:302', new WebhookResponse(302)];
        yield 'a permanent redirect, not followed' => ['status:308', new WebhookResponse(308)];
        yield 'an interim response first' => ['interim', new WebhookResponse(204)];
    }

    #[Test]
    #[DataProvider('answers')]
    public function anyAnswerIsReturnedAsItIs(string $mode, WebhookResponse $expected): void
    {
        $server = $this->serve($mode);

        self::assertEquals($expected, self::sender()->send(self::request($server)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSlowEndpointRunsOutTheDeadline(): void
    {
        $server = $this->serve('slow');
        $start = hrtime(true);

        try {
            self::sender(0.5)->send(self::request($server));
            self::fail('a slow endpoint answered within the deadline');
        } catch (DeliveryTimeoutException $e) {
            self::assertEquals(DeliveryTimeoutException::after(0.5), $e);
        }

        self::assertLessThan(1.5, (hrtime(true) - $start) / 1e9);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHandshakeThatNeverEndsRunsOutTheDeadline(): void
    {
        $server = $this->serve('silent');
        $start = hrtime(true);

        try {
            self::sender(0.5)->send(self::request($server));
            self::fail('a silent endpoint completed TLS');
        } catch (DeliveryTimeoutException $e) {
            self::assertEquals(DeliveryTimeoutException::after(0.5), $e);
        }

        self::assertLessThan(1.5, (hrtime(true) - $start) / 1e9);
    }

    #[Test]
    public function anEndpointThatHangsUpLosesTheConnection(): void
    {
        $server = $this->serve('close');

        $this->expectExceptionObject(ConnectionLostException::beforeResponse());

        self::sender()->send(self::request($server));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerThatIsNotHttpIsAProtocolFailure(): void
    {
        $server = $this->serve('garbage');

        $this->expectExceptionObject(MalformedResponseException::statusLine());

        self::sender()->send(self::request($server));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHugeHeadIsAProtocolFailure(): void
    {
        $server = $this->serve('huge');

        $this->expectExceptionObject(ResponseTooLargeException::beyond(HttpStream::MAX_HEAD));

        self::sender()->send(self::request($server));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEndpointWithoutTlsFailsTheHandshake(): void
    {
        $server = $this->serve('plain');

        $this->expectExceptionObject(TlsFailedException::handshake());

        self::sender()->send(self::request($server));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEndpointWithTls11AndNothingNewerFailsTheHandshake(): void
    {
        $server = $this->serve('old-tls');

        $this->expectExceptionObject(TlsFailedException::handshake());

        self::sender()->send(self::request($server));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCertificateTheTrustStoreDoesNotKnowFailsTheHandshake(): void
    {
        $server = $this->serve('status:200');

        $this->expectExceptionObject(TlsFailedException::handshake());

        new StreamSender(new AddressPolicy('127.0.0.0/8'), new StaticResolver(['localhost' => ['127.0.0.1']]), 5.0)->send(self::request($server));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCertificateForAnotherNameFailsTheHandshake(): void
    {
        $server = $this->serve('status:200');

        $this->expectExceptionObject(TlsFailedException::handshake());

        // The certificate names localhost; the URL names the address.
        self::sender()->send(new WebhookRequest(EndpointUrl::parse('https://127.0.0.1:' . $server->port . '/in'), [], '{}'));
    }

    #[Test]
    public function aClosedPortRefusesTheConnection(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($probe);
        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);

        try {
            self::sender()->send(new WebhookRequest(EndpointUrl::parse('https://localhost:' . substr($name, (int) strrpos($name, ':') + 1) . '/in'), [], '{}'));
            self::fail('a closed port accepted the connection');
        } catch (ConnectionFailedException $e) {
            self::assertSame(4162, $e->getCode());
            self::assertMatchesRegularExpression('/\A\[WH_4162\] Cannot connect to the endpoint \(error [1-9]\d*\)\.\z/', $e->getMessage());
        }
    }

    #[Test]
    public function theNextAddressIsTriedWhenOneRefusesTheConnection(): void
    {
        $server = $this->serve('status:202');
        $resolver = new StaticResolver(['localhost' => ['127.0.0.2', '127.0.0.1']]);

        $response = new StreamSender(new AddressPolicy('127.0.0.0/8'), $resolver, 5.0, self::$certificate->certificateFile)->send(self::request($server));

        self::assertSame(202, $response->status);
    }

    private function serve(string $mode): HttpsServerProcess
    {
        return $this->server = HttpsServerProcess::start($mode, self::$certificate);
    }

    private static function sender(float $timeout = 5.0): StreamSender
    {
        return new StreamSender(new AddressPolicy('127.0.0.0/8'), new StaticResolver(['localhost' => ['127.0.0.1']]), $timeout, self::$certificate->certificateFile);
    }

    private static function url(HttpsServerProcess $server, string $target): EndpointUrl
    {
        return EndpointUrl::parse('https://localhost:' . $server->port . $target);
    }

    private static function request(HttpsServerProcess $server): WebhookRequest
    {
        return new WebhookRequest(self::url($server, '/in'), ['webhook-id' => 'msg_1'], '{}');
    }
}
