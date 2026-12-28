<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\InvalidToleranceException;
use KaririCode\Webhook\Exception\MalformedHeaderException;
use KaririCode\Webhook\Exception\MissingHeaderException;
use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Exception\NoSupportedSignatureException;
use KaririCode\Webhook\Exception\SignatureMismatchException;
use KaririCode\Webhook\Exception\TimestampTooNewException;
use KaririCode\Webhook\Exception\TimestampTooOldException;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Signer;
use KaririCode\Webhook\SystemClock;
use KaririCode\Webhook\Tests\Support\FixedClock;
use KaririCode\Webhook\VerifiedWebhook;
use KaririCode\Webhook\Verifier;
use KaririCode\Webhook\WebhookMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Verifier::class)]
#[CoversClass(VerifiedWebhook::class)]
#[CoversClass(SystemClock::class)]
final class VerifierTest extends TestCase
{
    private const string PAYLOAD = '{"test": 2432232314}';

    private const int NOW = 1614265330;

    /** The signature of the Standard Webhooks reference test vector. */
    private const string SIGNATURE = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';

    #[Test]
    public function acceptsTheReferenceTestVector(): void
    {
        $webhook = self::verifier()->verify(self::PAYLOAD, self::headers());

        self::assertSame('msg_p5jXN8AQM9LWM0D4loKWxJek', $webhook->id);
        self::assertSame(self::PAYLOAD, $webhook->payload);
        self::assertSame('2021-02-25T15:02:10+00:00', $webhook->sentAt->format(DATE_ATOM));
    }

    #[Test]
    public function acceptsWhatTheSignerSigns(): void
    {
        $secret = Secret::generate();
        $message = WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1'], new DateTimeImmutable('@' . self::NOW));
        $headers = new Signer()->headers($message, new DateTimeImmutable('@' . self::NOW), $secret);

        $webhook = new Verifier([$secret], new FixedClock(new DateTimeImmutable('@' . self::NOW)))->verify($message->payload, $headers);

        self::assertSame($message->id, $webhook->id);
        self::assertSame(['invoice' => 'inv_1'], $webhook->message()->data);
    }

    #[Test]
    public function headerNamesMatchWithoutRegardToCaseAndListsGiveTheirFirstValue(): void
    {
        $headers = [
            'Webhook-Id' => ['msg_p5jXN8AQM9LWM0D4loKWxJek', 'ignored'],
            'WEBHOOK-TIMESTAMP' => [(string) self::NOW],
            'webhook-signature' => self::SIGNATURE,
            'Content-Type' => 'application/json',
            0 => 'a header without a name',
            'X-Empty' => [],
            'X-Number' => 7,
        ];

        self::assertSame('msg_p5jXN8AQM9LWM0D4loKWxJek', self::verifier()->verify(self::PAYLOAD, $headers)->id);
    }

    #[Test]
    public function theFirstSpellingOfAHeaderCounts(): void
    {
        $headers = self::headers() + ['WEBHOOK-ID' => 'msg_other'];

        self::assertSame('msg_p5jXN8AQM9LWM0D4loKWxJek', self::verifier()->verify(self::PAYLOAD, $headers)->id);
    }

    /** @return iterable<string, array{string}> */
    public static function headerNames(): iterable
    {
        yield 'id' => ['webhook-id'];
        yield 'timestamp' => ['webhook-timestamp'];
        yield 'signature' => ['webhook-signature'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('headerNames')]
    public function aMissingHeaderFails(string $name): void
    {
        $headers = self::headers();
        unset($headers[$name]);

        $this->expectExceptionObject(MissingHeaderException::named($name));

        self::verifier()->verify(self::PAYLOAD, $headers);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('headerNames')]
    public function aHeaderOverEightKibibytesIsMalformed(string $name): void
    {
        $this->expectExceptionObject(MalformedHeaderException::named($name));

        self::verifier()->verify(self::PAYLOAD, [$name => str_repeat('1', Verifier::MAX_HEADER_BYTES + 1)] + self::headers());
    }

    #[Test]
    public function aHeaderOfEightKibibytesIsRead(): void
    {
        $signatures = str_pad(self::SIGNATURE, Verifier::MAX_HEADER_BYTES, ' ', STR_PAD_LEFT);

        self::assertSame(self::PAYLOAD, self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => $signatures] + self::headers())->payload);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedIds(): iterable
    {
        yield 'empty' => [''];
        yield 'a dot' => ['msg.1'];
        yield 'a space' => ['msg 1'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformedIds')]
    public function aMalformedIdFails(string $id): void
    {
        $this->expectExceptionObject(MalformedHeaderException::named('webhook-id'));

        self::verifier()->verify(self::PAYLOAD, ['webhook-id' => $id] + self::headers());
    }

    /** @return iterable<string, array{string}> */
    public static function malformedTimestamps(): iterable
    {
        yield 'empty' => [''];
        yield 'a float' => ['161426533.0'];
        yield 'words' => ['invalid timestamp'];
        yield 'negative' => ['-161426533'];
        yield 'a plus sign' => ['+1614265330'];
        yield 'a leading zero' => ['01614265330'];
        yield 'a space' => [' 1614265330'];
        yield 'beyond 64 bits' => ['9223372036854775808'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformedTimestamps')]
    public function aMalformedTimestampFails(string $timestamp): void
    {
        $this->expectExceptionObject(MalformedHeaderException::named('webhook-timestamp'));

        self::verifier()->verify(self::PAYLOAD, ['webhook-timestamp' => $timestamp] + self::headers());
    }

    #[Test]
    public function theTimestampMayBeAsOldOrAsNewAsTheTolerance(): void
    {
        foreach ([self::NOW - 300, self::NOW + 300] as $now) {
            self::assertSame(self::PAYLOAD, self::verifier(new DateTimeImmutable('@' . $now))->verify(self::PAYLOAD, self::headers())->payload);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTimestampOlderThanTheToleranceFails(): void
    {
        $this->expectExceptionObject(TimestampTooOldException::beyond(300));

        self::verifier(new DateTimeImmutable('@' . (self::NOW + 301)))->verify(self::PAYLOAD, self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTimestampNewerThanTheToleranceFails(): void
    {
        $this->expectExceptionObject(TimestampTooNewException::beyond(300));

        self::verifier(new DateTimeImmutable('@' . (self::NOW - 301)))->verify(self::PAYLOAD, self::headers());
    }

    #[Test]
    public function theToleranceIsConfigurable(): void
    {
        $verifier = new Verifier([Secret::fromString(self::key())], new FixedClock(new DateTimeImmutable('@' . (self::NOW + 3600))), 3600);

        self::assertSame(self::PAYLOAD, $verifier->verify(self::PAYLOAD, self::headers())->payload);
        self::assertSame(self::PAYLOAD, new Verifier([Secret::fromString(self::key())], new FixedClock(new DateTimeImmutable('@' . (self::NOW + 1))), 1)->verify(self::PAYLOAD, self::headers())->payload);

        $this->expectExceptionObject(TimestampTooOldException::beyond(60));

        new Verifier([Secret::fromString(self::key())], new FixedClock(new DateTimeImmutable('@' . (self::NOW + 61))), 60)->verify(self::PAYLOAD, self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theTimestampIsCheckedBeforeTheSignature(): void
    {
        $this->expectExceptionObject(TimestampTooOldException::beyond(300));

        self::verifier(new DateTimeImmutable('@' . (self::NOW + 301)))->verify(self::PAYLOAD, ['webhook-signature' => 'v1,bad'] + self::headers());
    }

    /** @return iterable<string, array{string}> */
    public static function listsWithAMatch(): iterable
    {
        yield 'another signature first' => ['v1,Ceo5qEr07ixe2NLpvHk3FH9bwy/WavXrAFQ/9tdO6mc= ' . self::SIGNATURE];
        yield 'another version first' => ['v2,Ceo5qEr07ixe2NLpvHk3FH9bwy/WavXrAFQ/9tdO6mc= ' . self::SIGNATURE];
        yield 'an entry without a comma first' => ['invalid ' . self::SIGNATURE];
        yield 'malformed entries first' => ['v1, v1,,, ' . self::SIGNATURE];
        yield 'the match first' => [self::SIGNATURE . ' v1,Ceo5qEr07ixe2NLpvHk3FH9bwy/WavXrAFQ/9tdO6mc='];
    }

    #[Test]
    #[DataProvider('listsWithAMatch')]
    public function oneMatchingSignatureInTheListSuffices(string $signatures): void
    {
        self::assertSame(self::PAYLOAD, self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => $signatures] + self::headers())->payload);
    }

    #[Test]
    public function anyOfTheSecretsMayMatchWhileOneIsRotated(): void
    {
        $verifier = new Verifier([Secret::generate(), Secret::fromString(self::key())], new FixedClock(new DateTimeImmutable('@' . self::NOW)));

        self::assertSame(self::PAYLOAD, $verifier->verify(self::PAYLOAD, self::headers())->payload);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWrongSignatureFails(): void
    {
        $this->expectExceptionObject(SignatureMismatchException::noSecretMatches());

        self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => 'v1,dawfeoifkpqwoekfpqoekf'] + self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSignatureWithMoreAfterACommaFails(): void
    {
        $this->expectExceptionObject(SignatureMismatchException::noSecretMatches());

        self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => self::SIGNATURE . ',extra'] + self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aChangedPayloadFails(): void
    {
        $this->expectExceptionObject(SignatureMismatchException::noSecretMatches());

        self::verifier()->verify('{"test": 2432232315}', self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEmptyV1SignatureFails(): void
    {
        $this->expectExceptionObject(SignatureMismatchException::noSecretMatches());

        self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => 'v1,'] + self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRightSignatureUnderAnotherVersionFails(): void
    {
        $this->expectExceptionObject(NoSupportedSignatureException::inHeader());

        self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => 'v2,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE='] + self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aListWithoutAnyV1SignatureFails(): void
    {
        $this->expectExceptionObject(NoSupportedSignatureException::inHeader());

        self::verifier()->verify(self::PAYLOAD, ['webhook-signature' => 'invalid g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE='] + self::headers());
    }

    #[Test]
    #[Group('fail-closed')]
    public function verifyingNeedsASecret(): void
    {
        $this->expectExceptionObject(NoSecretException::given());

        new Verifier([]);
    }

    /** @return iterable<string, array{int}> */
    public static function tolerancesOutOfBounds(): iterable
    {
        yield 'zero' => [0];
        yield 'over an hour' => [3601];
    }

    #[Test]
    #[DataProvider('tolerancesOutOfBounds')]
    public function theToleranceIsOneSecondToAnHour(int $tolerance): void
    {
        $this->expectExceptionObject(InvalidToleranceException::outOfRange(3600));

        new Verifier([Secret::generate()], new FixedClock(), $tolerance);
    }

    #[Test]
    public function theSystemClockIsTheDefault(): void
    {
        $secret = Secret::generate();
        $message = WebhookMessage::create('ping', [], new DateTimeImmutable());
        $headers = new Signer()->headers($message, new SystemClock()->now(), $secret);

        self::assertSame($message->id, new Verifier([$secret])->verify($message->payload, $headers)->id);
        self::assertEqualsWithDelta(time(), new SystemClock()->now()->getTimestamp(), 1);
    }

    /** @return array<string, string> */
    private static function headers(): array
    {
        return [
            'webhook-id' => 'msg_p5jXN8AQM9LWM0D4loKWxJek',
            'webhook-timestamp' => (string) self::NOW,
            'webhook-signature' => self::SIGNATURE,
        ];
    }

    private static function verifier(DateTimeImmutable $now = new DateTimeImmutable('@' . self::NOW)): Verifier
    {
        return new Verifier([Secret::fromString(self::key())], new FixedClock($now));
    }

    /** The public key of the Standard Webhooks reference test vector, joined when the test runs (Specification §23.5). */
    private static function key(): string
    {
        return 'whsec_' . implode('', ['MfKQ9r8GKYqrTwjU', 'PD8ILPZIo2LaLaSw']);
    }
}
