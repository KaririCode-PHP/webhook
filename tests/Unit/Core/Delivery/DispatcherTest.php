<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Delivery;

use DateTimeImmutable;
use KaririCode\Webhook\Core\Delivery\DeliveryResult;
use KaririCode\Webhook\Core\Delivery\Dispatcher;
use KaririCode\Webhook\Core\Delivery\Endpoint;
use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Core\Delivery\Outcome;
use KaririCode\Webhook\Core\Delivery\RetrySchedule;
use KaririCode\Webhook\Core\Delivery\WebhookResponse;
use KaririCode\Webhook\Exception\AddressRejectedException;
use KaririCode\Webhook\Exception\ConnectFailedException;
use KaririCode\Webhook\Exception\ConnectionLostException;
use KaririCode\Webhook\Exception\DeliveryFailedException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\EndpointGoneException;
use KaririCode\Webhook\Exception\EndpointThrottledException;
use KaririCode\Webhook\Exception\InvalidAttemptException;
use KaririCode\Webhook\Exception\MalformedResponseException;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Tests\Support\FixedClock;
use KaririCode\Webhook\Tests\Support\ScriptedSender;
use KaririCode\Webhook\Verifier;
use KaririCode\Webhook\WebhookMessage;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(Dispatcher::class)]
final class DispatcherTest extends TestCase
{
    private const string NOW = '2026-12-16 12:00:00 UTC';

    #[Test]
    public function aSignedJsonRequestIsSentAnd2xxDelivers(): void
    {
        $secret = Secret::generate();
        $sender = new ScriptedSender(new WebhookResponse(204));
        $message = self::message();

        $result = self::dispatcher($sender)->deliver($message, new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), $secret));

        self::assertSame([Outcome::Delivered, 1, 204, null, null], [$result->outcome, $result->attempt, $result->status, $result->retryAt, $result->failure]);
        self::assertCount(1, $sender->requests);
        $request = $sender->requests[0];
        self::assertSame('https://hooks.example.com/in', $request->url->value);
        self::assertSame($message->payload, $request->body);
        self::assertSame(['webhook-id', 'webhook-timestamp', 'webhook-signature', 'content-type', 'user-agent'], array_keys($request->headers));
        self::assertSame((string) new DateTimeImmutable(self::NOW)->getTimestamp(), $request->headers['webhook-timestamp']);
        self::assertSame('application/json', $request->headers['content-type']);
        self::assertSame('KaririCode-Webhook', $request->headers['user-agent']);
        self::assertSame($message->id, new Verifier([$secret], new FixedClock(new DateTimeImmutable(self::NOW)))->verify($request->body, $request->headers)->id);
    }

    #[Test]
    public function everySecretOfTheEndpointSigns(): void
    {
        $sender = new ScriptedSender(new WebhookResponse(200));

        self::dispatcher($sender)->deliver(self::message(), new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate(), Secret::generate()));

        self::assertCount(2, explode(' ', $sender->requests[0]->headers['webhook-signature']));
    }

    #[Test]
    public function theLast2xxDeliversAndTheFirst3xxDoesNot(): void
    {
        self::assertSame(Outcome::Delivered, self::deliver(new WebhookResponse(299))->outcome);
        self::assertSame(Outcome::Retry, self::deliver(new WebhookResponse(300))->outcome);
    }

    #[Test]
    public function aGoneEndpointIsNotTriedAgain(): void
    {
        $result = self::deliver(new WebhookResponse(410, '60'));

        self::assertSame([Outcome::EndpointGone, 410, null], [$result->outcome, $result->status, $result->retryAt]);
        self::assertEquals(EndpointGoneException::gone(), $result->failure);
    }

    /** @return iterable<string, array{int, int}> */
    public static function delays(): iterable
    {
        yield 'after the first attempt' => [1, 5];
        yield 'after the second' => [2, 300];
        yield 'after the third' => [3, 1800];
        yield 'after the ninth' => [9, 86400];
    }

    #[Test]
    #[DataProvider('delays')]
    public function aFailedAttemptIsTriedAgainAfterTheSchedulesDelay(int $attempt, int $delay): void
    {
        $result = self::deliver(new WebhookResponse(500), $attempt);

        self::assertSame([Outcome::Retry, $attempt, 500], [$result->outcome, $result->attempt, $result->status]);
        self::assertSame($delay, self::wait($result));
        self::assertEquals(DeliveryFailedException::status(500), $result->failure);
    }

    #[Test]
    public function afterTheLastAttemptTheMessageIsDeadLettered(): void
    {
        $result = self::deliver(new WebhookResponse(500), 10);

        self::assertSame([Outcome::DeadLettered, 10, 500, null], [$result->outcome, $result->attempt, $result->status, $result->retryAt]);
        self::assertEquals(DeliveryFailedException::status(500), $result->failure);
    }

    /** @return iterable<string, array{int}> */
    public static function throttling(): iterable
    {
        yield 'too many requests' => [429];
        yield 'bad gateway' => [502];
        yield 'gateway timeout' => [504];
    }

    #[Test]
    #[DataProvider('throttling')]
    public function aRequestToSlowDownIsThrottled(int $status): void
    {
        $result = self::deliver(new WebhookResponse($status));

        self::assertSame([Outcome::Throttled, $status, 5], [$result->outcome, $result->status, self::wait($result)]);
        self::assertEquals(EndpointThrottledException::status($status), $result->failure);
    }

    #[Test]
    public function aThrottledLastAttemptIsDeadLettered(): void
    {
        $result = self::deliver(new WebhookResponse(429, '60'), 10);

        self::assertSame([Outcome::DeadLettered, 429, null], [$result->outcome, $result->status, $result->retryAt]);
        self::assertEquals(EndpointThrottledException::status(429), $result->failure);
    }

    #[Test]
    public function unavailableIsAFailureNotAThrottle(): void
    {
        self::assertSame(Outcome::Retry, self::deliver(new WebhookResponse(503))->outcome);
        self::assertSame(Outcome::Retry, self::deliver(new WebhookResponse(500))->outcome);
    }

    /** @return iterable<string, array{string|null, int, int}> */
    public static function retryAfter(): iterable
    {
        yield 'seconds longer than the delay' => ['120', 1, 120];
        yield 'seconds shorter than the delay' => ['60', 3, 1800];
        yield 'zero seconds' => ['0', 1, 5];
        yield 'seconds beyond the longest delay' => ['864000', 1, 86400];
        yield 'an HTTP-date ten minutes ahead' => ['Wed, 16 Dec 2026 12:10:00 GMT', 1, 600];
        yield 'an HTTP-date in the past' => ['Wed, 16 Dec 2026 11:00:00 GMT', 1, 5];
        yield 'an HTTP-date without GMT' => ['Wed, 16 Dec 2026 12:10:00 UTC', 1, 5];
        yield 'words' => ['soon', 1, 5];
        yield 'eleven digits' => ['10000000000', 1, 5];
        yield 'a negative number' => ['-120', 1, 5];
        yield 'none' => [null, 1, 5];
    }

    #[Test]
    #[DataProvider('retryAfter')]
    public function retryAfterPostponesTheNextAttemptUpToTheLongestDelay(?string $retryAfter, int $attempt, int $wait): void
    {
        self::assertSame($wait, self::wait(self::deliver(new WebhookResponse(503, $retryAfter), $attempt)));
        self::assertSame($wait, self::wait(self::deliver(new WebhookResponse(429, $retryAfter), $attempt)));
    }

    /** @return iterable<string, array{Throwable}> */
    public static function noAnswer(): iterable
    {
        yield 'a lost connection' => [ConnectionLostException::beforeResponse()];
        yield 'a refused connection' => [ConnectFailedException::withError(111)];
        yield 'a timeout' => [DeliveryTimeoutException::after(15.0)];
        yield 'a response that is not HTTP' => [MalformedResponseException::statusLine()];
    }

    #[Test]
    #[DataProvider('noAnswer')]
    public function anAttemptWithoutAnAnswerIsTriedAgain(Throwable $failure): void
    {
        $result = self::deliver($failure);

        self::assertSame([Outcome::Retry, null, 5], [$result->outcome, $result->status, self::wait($result)]);
        self::assertSame($failure, $result->failure);

        $last = self::deliver($failure, 10);

        self::assertSame([Outcome::DeadLettered, null, null], [$last->outcome, $last->status, $last->retryAt]);
        self::assertSame($failure, $last->failure);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedAddressIsDeadLetteredAtOnce(): void
    {
        $refused = AddressRejectedException::notPermitted();
        $result = self::deliver($refused);

        self::assertSame([Outcome::DeadLettered, 1, null, null], [$result->outcome, $result->attempt, $result->status, $result->retryAt]);
        self::assertSame($refused, $result->failure);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRedirectIsAFailedAttempt(): void
    {
        foreach ([301, 302, 303, 307, 308] as $status) {
            $result = self::deliver(new WebhookResponse($status));

            self::assertSame([Outcome::Retry, $status], [$result->outcome, $result->status]);
        }
    }

    #[Test]
    public function aFailureOfAnotherKindIsNotSwallowed(): void
    {
        $this->expectException(LogicException::class);

        self::deliver(new LogicException('a defect of the sender'));
    }

    /** @return iterable<string, array{int}> */
    public static function attemptsOutOfTheSchedule(): iterable
    {
        yield 'zero' => [0];
        yield 'one past the last' => [11];
    }

    #[Test]
    #[DataProvider('attemptsOutOfTheSchedule')]
    public function theAttemptIsOneTheScheduleHas(int $attempt): void
    {
        $this->expectExceptionObject(InvalidAttemptException::beyond(10));

        self::deliver(new WebhookResponse(200), $attempt);
    }

    #[Test]
    #[Group('fail-closed')]
    public function byDefaultTheStreamSenderRefusesAPrivateAddressWithoutConnecting(): void
    {
        $result = new Dispatcher()->deliver(self::message(), new Endpoint(EndpointUrl::parse('https://127.0.0.1:9/'), Secret::generate()));

        self::assertSame(Outcome::DeadLettered, $result->outcome);
        self::assertEquals(AddressRejectedException::notPermitted(), $result->failure);
    }

    private static function deliver(WebhookResponse|Throwable $answer, int $attempt = 1): DeliveryResult
    {
        return self::dispatcher(new ScriptedSender($answer))->deliver(self::message(), new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate()), $attempt);
    }

    private static function dispatcher(ScriptedSender $sender): Dispatcher
    {
        return new Dispatcher($sender, new RetrySchedule(jitterPercent: 0), new FixedClock(new DateTimeImmutable(self::NOW)));
    }

    private static function message(): WebhookMessage
    {
        return WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1'], new DateTimeImmutable(self::NOW));
    }

    /** The seconds from the attempt to the next one. */
    private static function wait(DeliveryResult $result): ?int
    {
        return $result->retryAt === null ? null : $result->retryAt->getTimestamp() - new DateTimeImmutable(self::NOW)->getTimestamp();
    }
}
