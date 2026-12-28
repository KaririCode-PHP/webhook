<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Delivery;

use KaririCode\Webhook\Core\Delivery\Deadline;
use KaririCode\Webhook\Core\Delivery\HttpStream;
use KaririCode\Webhook\Core\Delivery\WebhookResponse;
use KaririCode\Webhook\Exception\ConnectionLostException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\MalformedResponseException;
use KaririCode\Webhook\Exception\ResponseTooLargeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The exchange over a connected pair of sockets, the endpoint's side written by the test. */
#[CoversClass(HttpStream::class)]
#[CoversClass(Deadline::class)]
#[CoversClass(WebhookResponse::class)]
final class HttpStreamTest extends TestCase
{
    /** @var resource */
    private mixed $endpoint;

    private HttpStream $exchange;

    protected function setUp(): void
    {
        $this->exchange = $this->pair(5.0);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->endpoint)) {
            fclose($this->endpoint);
        }
    }

    #[Test]
    public function writesTheWholeRequestInChunks(): void
    {
        $request = str_repeat('0123456789', 10_000);

        $this->exchange->write($request);

        self::assertSame($request, stream_get_contents($this->endpoint, strlen($request)));
    }

    #[Test]
    public function readsTheStatusAndIgnoresTheBody(): void
    {
        self::assertEquals(new WebhookResponse(200), $this->answer("HTTP/1.1 200 OK\r\nContent-Length: 4\r\n\r\nbody"));
    }

    /** @return iterable<string, array{string, WebhookResponse}> */
    public static function responses(): iterable
    {
        yield 'HTTP/1.0' => ["HTTP/1.0 204 No Content\r\n\r\n", new WebhookResponse(204)];
        yield 'no reason phrase' => ["HTTP/1.1 503\r\n\r\n", new WebhookResponse(503)];
        yield 'an empty reason phrase' => ["HTTP/1.1 503 \r\n\r\n", new WebhookResponse(503)];
        yield 'a reason beyond ASCII' => ["HTTP/1.1 200 Tudo certo, ação\r\n\r\n", new WebhookResponse(200)];
        yield 'Retry-After in any case, trimmed' => ["HTTP/1.1 429 Slow Down\r\nRETRY-after: \t 120 \t\r\n\r\n", new WebhookResponse(429, '120')];
        yield 'the first Retry-After counts' => ["HTTP/1.1 503 Busy\r\nRetry-After: 60\r\nRetry-After: 600\r\n\r\n", new WebhookResponse(503, '60')];
        yield 'an empty Retry-After' => ["HTTP/1.1 503 Busy\r\nRetry-After:\r\n\r\n", new WebhookResponse(503, '')];
        yield 'an HTTP-date' => ["HTTP/1.1 503 Busy\r\nRetry-After: Wed, 16 Dec 2026 12:10:00 GMT\r\n\r\n", new WebhookResponse(503, 'Wed, 16 Dec 2026 12:10:00 GMT')];
        yield 'interim responses skipped' => ["HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 103 Early Hints\r\nLink: </a.css>; rel=preload\r\nRetry-After: 9\r\n\r\nHTTP/1.1 204 No Content\r\n\r\n", new WebhookResponse(204)];
        yield 'a header without a value' => ["HTTP/1.1 202 Accepted\r\nX-Empty:\r\n\r\n", new WebhookResponse(202)];
    }

    #[Test]
    #[DataProvider('responses')]
    public function readsTheFinalResponseHead(string $answer, WebhookResponse $expected): void
    {
        self::assertEquals($expected, $this->answer($answer));
    }

    /** @return iterable<string, array{string, MalformedResponseException}> */
    public static function malformed(): iterable
    {
        yield 'not HTTP' => ["hello\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'HTTP/2' => ["HTTP/2 200\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'lowercase' => ["http/1.1 200 OK\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'a two-digit status' => ["HTTP/1.1 20 OK\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'status 600' => ["HTTP/1.1 600 X\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'status 099' => ["HTTP/1.1 099 X\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'no space before the reason' => ["HTTP/1.1 200OK\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'a control character in the reason' => ["HTTP/1.1 200 O\x01K\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'switching protocols, never asked for' => ["HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\n\r\n", MalformedResponseException::statusLine()];
        yield 'a header without a colon' => ["HTTP/1.1 200 OK\r\nX-Bad header\r\n\r\n", MalformedResponseException::headerLine()];
        yield 'an obsolete line folding' => ["HTTP/1.1 200 OK\r\nX-A: 1\r\n folded\r\n\r\n", MalformedResponseException::headerLine()];
        yield 'a space before the colon' => ["HTTP/1.1 200 OK\r\nX-A : 1\r\n\r\n", MalformedResponseException::headerLine()];
        yield 'an empty name' => ["HTTP/1.1 200 OK\r\n: 1\r\n\r\n", MalformedResponseException::headerLine()];
        yield 'a control character in a value' => ["HTTP/1.1 200 OK\r\nX-A: 1\x00\r\n\r\n", MalformedResponseException::headerLine()];
        yield 'a bare line feed' => ["HTTP/1.1 200 OK\nX-A: 1\r\n\r\n", MalformedResponseException::statusLine()];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformed')]
    public function refusesAHeadThatIsNotHttp(string $answer, MalformedResponseException $expected): void
    {
        $this->expectExceptionObject($expected);

        $this->answer($answer);
    }

    #[Test]
    public function aHeadOfSixteenKibibytesIsTheLargest(): void
    {
        $head = "HTTP/1.1 200 OK\r\nX-Padding: ";
        $padding = HttpStream::MAX_HEAD - strlen($head) - 4;

        self::assertEquals(new WebhookResponse(200), $this->answer($head . str_repeat('a', $padding) . "\r\n\r\n"));

        $this->exchange = $this->pair(5.0);
        $this->expectExceptionObject(ResponseTooLargeException::beyond(HttpStream::MAX_HEAD));

        $this->answer($head . str_repeat('a', $padding + 1) . "\r\n\r\n");
    }

    #[Test]
    #[Group('fail-closed')]
    public function interimHeadsCountTowardTheLimit(): void
    {
        $interim = "HTTP/1.1 103 Early Hints\r\nLink: " . str_repeat('a', 9000) . "\r\n\r\n";

        $this->expectExceptionObject(ResponseTooLargeException::beyond(HttpStream::MAX_HEAD));

        $this->answer($interim . $interim . "HTTP/1.1 200 OK\r\n\r\n");
    }

    #[Test]
    public function anEndpointThatHangsUpBeforeTheHeadLosesTheConnection(): void
    {
        $this->expectExceptionObject(ConnectionLostException::beforeResponse());

        $this->answer("HTTP/1.1 200 OK\r\nX-A: 1\r\n");
    }

    #[Test]
    public function writingToAClosedConnectionLosesIt(): void
    {
        fclose($this->endpoint);

        $this->expectExceptionObject(ConnectionLostException::beforeResponse());

        $this->exchange->write('POST / HTTP/1.1');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSilentEndpointRunsOutTheDeadline(): void
    {
        $exchange = $this->pair(0.2);
        $start = hrtime(true);

        try {
            $exchange->response();
            self::fail('a silent endpoint answered');
        } catch (DeliveryTimeoutException $e) {
            self::assertEquals(DeliveryTimeoutException::after(0.2), $e);
        }

        self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSlowHeadRunsOutTheDeadlineAcrossReads(): void
    {
        $exchange = $this->pair(0.3);
        fwrite($this->endpoint, "HTTP/1.1 200 OK\r\n");

        $this->expectExceptionObject(DeliveryTimeoutException::after(0.3));

        $exchange->response();
    }

    #[Test]
    #[Group('fail-closed')]
    public function nothingIsWrittenOnceTheDeadlineHasPassed(): void
    {
        $exchange = $this->pair(0.000001);
        usleep(1000);

        try {
            $exchange->write('POST / HTTP/1.1');
            self::fail('a write after the deadline went out');
        } catch (DeliveryTimeoutException $e) {
            self::assertEquals(DeliveryTimeoutException::after(0.000001), $e);
        }

        stream_set_blocking($this->endpoint, false);
        self::assertSame('', (string) fread($this->endpoint, 100));
    }

    #[Test]
    public function aDeadlineCountsDownOnTheMonotonicClock(): void
    {
        $deadline = Deadline::in(0.5);

        self::assertGreaterThan(0.4, $deadline->remaining());
        self::assertLessThanOrEqual(0.5, $deadline->remaining());
        self::assertFalse($deadline->expired());
        self::assertSame(0.0, Deadline::in(-1.0)->remaining());
        self::assertTrue(Deadline::in(0.0)->expired());

        $short = Deadline::in(0.02);
        usleep(30_000);

        self::assertTrue($short->expired());
        self::assertSame(0.0, $short->remaining());
    }

    #[Test]
    public function closeReleasesTheSocket(): void
    {
        $this->exchange->close();

        self::assertSame('', (string) fread($this->endpoint, 1));
        self::assertTrue(feof($this->endpoint));
    }

    private function answer(string $response): WebhookResponse
    {
        fwrite($this->endpoint, $response);
        fclose($this->endpoint);

        return $this->exchange->response();
    }

    private function pair(float $seconds): HttpStream
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

        if ($pair === false) {
            throw new RuntimeException('Cannot create a socket pair.');
        }

        [$client, $this->endpoint] = $pair;

        return new HttpStream($client, Deadline::in($seconds), $seconds);
    }
}
