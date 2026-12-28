<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Delivery;

use DateTimeImmutable;
use KaririCode\Webhook\Core\Delivery\DeliveryResult;
use KaririCode\Webhook\Core\Delivery\Endpoint;
use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Core\Delivery\Outcome;
use KaririCode\Webhook\Core\Delivery\WebhookRequest;
use KaririCode\Webhook\Core\Delivery\WebhookResponse;
use KaririCode\Webhook\Exception\DeliveryFailedException;
use KaririCode\Webhook\Exception\EndpointGoneException;
use KaririCode\Webhook\Exception\HttpProtocolException;
use KaririCode\Webhook\Exception\InvalidHeaderException;
use KaririCode\Webhook\Exception\MalformedResponseException;
use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Secret;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The values an attempt is made of: the endpoint, the request, the response, the result. */
#[CoversClass(Endpoint::class)]
#[CoversClass(WebhookRequest::class)]
#[CoversClass(WebhookResponse::class)]
#[CoversClass(DeliveryResult::class)]
#[CoversClass(Outcome::class)]
final class MessagesOfAnAttemptTest extends TestCase
{
    #[Test]
    public function anEndpointKeepsItsSecretsInOrder(): void
    {
        $current = Secret::generate();
        $previous = Secret::generate();
        $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), $current, $previous);

        self::assertSame([$current, $previous], $endpoint->secrets);
        self::assertSame('https://hooks.example.com/in', $endpoint->url->value);
        self::assertSame([$current], new Endpoint($endpoint->url, ...['named' => $current])->secrets);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEndpointNeedsASecret(): void
    {
        $this->expectExceptionObject(NoSecretException::given());

        new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'));
    }

    #[Test]
    public function aRequestCarriesWhatItIsGiven(): void
    {
        $request = new WebhookRequest(EndpointUrl::parse('https://hooks.example.com/in'), ['webhook-id' => 'msg_1', 'X-Tab' => "a\tb", 'X-Empty' => ''], '{}');

        self::assertSame(['webhook-id' => 'msg_1', 'X-Tab' => "a\tb", 'X-Empty' => ''], $request->headers);
        self::assertSame('{}', $request->body);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidHeaders(): iterable
    {
        yield 'an empty name' => ['', 'x'];
        yield 'a space in the name' => ['X Header', 'x'];
        yield 'a colon in the name' => ['X:Header', 'x'];
        yield 'a line break in the value' => ['X-Header', "a\r\nInjected: yes"];
        yield 'a bare line feed in the value' => ['X-Header', "a\nb"];
        yield 'a control character in the value' => ['X-Header', "a\x00b"];
        yield 'beyond ASCII in the value' => ['X-Header', 'ação'];
        yield 'Host, which the sender writes' => ['Host', 'evil.example'];
        yield 'Content-Length, in any case' => ['CONTENT-LENGTH', '1'];
        yield 'Connection' => ['connection', 'keep-alive'];
        yield 'Transfer-Encoding' => ['Transfer-Encoding', 'chunked'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidHeaders')]
    public function aHeaderThatCouldBreakTheRequestIsRefused(string $name, string $value): void
    {
        $this->expectExceptionObject(InvalidHeaderException::named($name));

        new WebhookRequest(EndpointUrl::parse('https://hooks.example.com/in'), [$name => $value], '{}');
    }

    #[Test]
    public function aResponseHasAFinalStatus(): void
    {
        self::assertSame([200, null], [new WebhookResponse(200)->status, new WebhookResponse(200)->retryAfter]);
        self::assertSame([599, '120'], [new WebhookResponse(599, '120')->status, new WebhookResponse(599, '120')->retryAfter]);

        foreach ([199, 600, 100] as $status) {
            try {
                new WebhookResponse($status);
                self::fail("status {$status} was accepted");
            } catch (HttpProtocolException $e) {
                self::assertEquals(MalformedResponseException::statusCode(), $e);
            }
        }
    }

    #[Test]
    public function eachOutcomeHasItsResult(): void
    {
        $at = new DateTimeImmutable('2026-12-16 12:05:00 UTC');
        $failure = DeliveryFailedException::status(500);
        $gone = EndpointGoneException::gone();

        self::assertEquals([Outcome::Delivered, 1, 204, null, null], self::fields(DeliveryResult::delivered(1, 204)));
        self::assertEquals([Outcome::Retry, 2, 500, $at, $failure], self::fields(DeliveryResult::retry(2, 500, $at, $failure)));
        self::assertEquals([Outcome::Retry, 3, null, $at, $failure], self::fields(DeliveryResult::retry(3, null, $at, $failure)));
        self::assertEquals([Outcome::Throttled, 4, 429, $at, $failure], self::fields(DeliveryResult::throttled(4, 429, $at, $failure)));
        self::assertEquals([Outcome::EndpointGone, 5, 410, null, $gone], self::fields(DeliveryResult::endpointGone(5, $gone)));
        self::assertEquals([Outcome::DeadLettered, 10, 500, null, $failure], self::fields(DeliveryResult::deadLettered(10, 500, $failure)));
    }

    #[Test]
    public function onlyRetryAndThrottledAreNotFinal(): void
    {
        self::assertSame(
            ['delivered' => true, 'retry' => false, 'throttled' => false, 'endpoint_gone' => true, 'dead_lettered' => true],
            array_combine(array_map(static fn(Outcome $outcome): string => $outcome->value, Outcome::cases()), array_map(static fn(Outcome $outcome): bool => $outcome->isFinal(), Outcome::cases())),
        );
    }

    /** @return list<mixed> */
    private static function fields(DeliveryResult $result): array
    {
        return [$result->outcome, $result->attempt, $result->status, $result->retryAt, $result->failure];
    }
}
