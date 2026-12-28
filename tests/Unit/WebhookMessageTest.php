<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\InvalidDataException;
use KaririCode\Webhook\Exception\InvalidIdException;
use KaririCode\Webhook\Exception\InvalidPayloadException;
use KaririCode\Webhook\Exception\InvalidTypeException;
use KaririCode\Webhook\Exception\PayloadTooLargeException;
use KaririCode\Webhook\WebhookMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookMessage::class)]
final class WebhookMessageTest extends TestCase
{
    private const string TIMESTAMP = '"timestamp":"2026-12-16T12:00:00.000000Z"';

    #[Test]
    public function createEncodesThePayloadOnceInTheStandardShape(): void
    {
        $message = WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1', 'amount' => 10.0, 'path' => 'a/b', 'name' => 'José', 'lines' => [1, 2]], new DateTimeImmutable('2026-12-16 09:00:00.250000 -0300'), 'msg_1');

        self::assertSame('{"type":"invoice.paid","timestamp":"2026-12-16T12:00:00.250000Z","data":{"invoice":"inv_1","amount":10.0,"path":"a/b","name":"José","lines":[1,2]}}', $message->payload);
        self::assertSame('msg_1', $message->id);
        self::assertSame('invoice.paid', $message->type);
        self::assertSame('2026-12-16T12:00:00.250000+00:00', $message->timestamp->format('Y-m-d\TH:i:s.uP'));
        self::assertSame(['invoice' => 'inv_1', 'amount' => 10.0, 'path' => 'a/b', 'name' => 'José', 'lines' => [1, 2]], $message->data);
    }

    #[Test]
    public function emptyDataIsAnEmptyObject(): void
    {
        self::assertSame('{"type":"ping",' . self::TIMESTAMP . ',"data":{}}', self::message('ping', [])->payload);
    }

    #[Test]
    public function createDrawsARandomIdWhenNoneIsGiven(): void
    {
        $first = WebhookMessage::create('ping', [], new DateTimeImmutable());
        $second = WebhookMessage::create('ping', [], new DateTimeImmutable());

        self::assertMatchesRegularExpression('/\Amsg_[0-9a-f]{32}\z/', $first->id);
        self::assertNotSame($first->id, $second->id);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'a dot, the separator of the signed content' => ['msg.1'];
        yield 'a space' => ['msg 1'];
        yield 'a line break' => ["msg\n1"];
        yield 'a control character' => ["msg\x7F"];
        yield 'beyond ASCII' => ['msgé'];
        yield 'over 256 characters' => [str_repeat('a', 257)];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidIds')]
    public function anIdBreakingTheRuleIsRefused(string $id): void
    {
        $this->expectExceptionObject(InvalidIdException::malformed());

        WebhookMessage::create('ping', [], new DateTimeImmutable(), $id);
    }

    #[Test]
    public function anIdMayBePrintableAsciiButTheSpaceAndTheDot(): void
    {
        $punctuation = '!"#$%&\'()*+,-/:;<=>?@[\]^_`{|}~';

        self::assertSame($punctuation, self::message('ping', [], $punctuation)->id);
        self::assertSame(str_repeat('a', 256), self::message('ping', [], str_repeat('a', 256))->id);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'an empty segment' => ['invoice..paid'];
        yield 'a leading dot' => ['.paid'];
        yield 'a trailing dot' => ['paid.'];
        yield 'a space' => ['invoice paid'];
        yield 'a slash' => ['invoice/paid'];
        yield 'beyond ASCII' => ['fatura.paga.é'];
        yield 'over 128 characters' => [str_repeat('a', 129)];
    }

    #[Test]
    #[DataProvider('invalidTypes')]
    public function aTypeBreakingTheRuleIsRefused(string $type): void
    {
        $this->expectExceptionObject(InvalidTypeException::malformed());

        self::message($type, []);
    }

    #[Test]
    public function aTypeHasSegmentsOfLettersDigitsUnderscoresAndHyphens(): void
    {
        self::assertSame('Invoice.Paid-v2_beta.3', self::message('Invoice.Paid-v2_beta.3', [])->type);
        self::assertSame(str_repeat('a', 128), self::message(str_repeat('a', 128), [])->type);
    }

    #[Test]
    public function aListIsNotAnObject(): void
    {
        $this->expectExceptionObject(InvalidDataException::notAnObject());

        self::message('ping', ['a', 'b']);
    }

    #[Test]
    public function dataJsonCannotEncodeIsRefusedWithTheReason(): void
    {
        try {
            self::message('ping', ['name' => "\xB1"]);
            self::fail('the data was accepted');
        } catch (InvalidDataException $e) {
            self::assertSame('[WH_4102] The data must encode as a JSON object: JSON cannot encode it.', $e->getMessage());
            self::assertInstanceOf(\JsonException::class, $e->getPrevious());
            self::assertSame('Malformed UTF-8 characters, possibly incorrectly encoded', $e->getPrevious()->getMessage(), 'the reason stays in the previous exception (E-047)');
        }
    }

    #[Test]
    public function aNumberJsonCannotHoldIsRefused(): void
    {
        try {
            self::message('ping', ['ratio' => NAN]);
            self::fail('the data was accepted');
        } catch (InvalidDataException $e) {
            self::assertSame('[WH_4102] The data must encode as a JSON object: JSON cannot encode it.', $e->getMessage());
            self::assertInstanceOf(\JsonException::class, $e->getPrevious());
            self::assertSame('Inf and NaN cannot be JSON encoded', $e->getPrevious()->getMessage(), 'the reason stays in the previous exception (E-047)');
        }
    }

    #[Test]
    public function aPayloadOfOneMebibyteIsTheLargest(): void
    {
        $overhead = strlen(self::message('ping', ['x' => ''])->payload);
        $largest = self::message('ping', ['x' => str_repeat('y', WebhookMessage::MAX_PAYLOAD_BYTES - $overhead)]);

        self::assertSame(WebhookMessage::MAX_PAYLOAD_BYTES, strlen($largest->payload));

        $this->expectExceptionObject(PayloadTooLargeException::beyond(WebhookMessage::MAX_PAYLOAD_BYTES));

        self::message('ping', ['x' => str_repeat('y', WebhookMessage::MAX_PAYLOAD_BYTES - $overhead + 1)]);
    }

    #[Test]
    public function fromPayloadReadsBackWhatCreateWrote(): void
    {
        $sent = self::message('invoice.paid', ['invoice' => 'inv_1', 'lines' => [['sku' => 'A', 'qty' => 2]]]);
        $read = WebhookMessage::fromPayload($sent->id, $sent->payload);

        self::assertSame($sent->payload, $read->payload);
        self::assertSame('invoice.paid', $read->type);
        self::assertSame($sent->data, $read->data);
        self::assertEquals($sent->timestamp, $read->timestamp);
    }

    #[Test]
    public function fromPayloadReadsAnotherSendersTimestampInUtcAndKeepsTheBytes(): void
    {
        $payload = '{"data": {"id": 7}, "type": "user.created", "timestamp": "2022-11-03T17:26:10.344522123-03:00", "extra": true}';
        $message = WebhookMessage::fromPayload('msg_2KWPBgLlAfxdpx2AI54pPJ85f4W', $payload);

        self::assertSame($payload, $message->payload);
        self::assertSame('2022-11-03T20:26:10.344522+00:00', $message->timestamp->format('Y-m-d\TH:i:s.uP'));
        self::assertSame(['id' => 7], $message->data);
    }

    #[Test]
    public function fromPayloadTakesEmptyDataWrittenEitherWay(): void
    {
        self::assertSame([], WebhookMessage::fromPayload('m', '{"type":"a",' . self::TIMESTAMP . ',"data":{}}')->data);
        self::assertSame([], WebhookMessage::fromPayload('m', '{"type":"a",' . self::TIMESTAMP . ',"data":[]}')->data);
    }

    /** @return iterable<string, array{string, InvalidPayloadException}> */
    public static function invalidPayloads(): iterable
    {
        $time = self::TIMESTAMP;
        $type = InvalidPayloadException::typeNotAString();
        $data = InvalidPayloadException::dataNotAnObject();
        $iso = InvalidPayloadException::timestampMalformed();

        yield 'not JSON' => ['{"type":', InvalidPayloadException::notJson()];
        yield 'a string' => ['"invoice.paid"', InvalidPayloadException::notAnObject()];
        yield 'a list' => ['[1,2]', $type];
        yield 'no type' => ["{{$time},\"data\":{}}", $type];
        yield 'a number as type' => ["{\"type\":1,{$time},\"data\":{}}", $type];
        yield 'a type with a space' => ["{\"type\":\"a b\",{$time},\"data\":{}}", $type];
        yield 'no data' => ["{\"type\":\"a\",{$time}}", $data];
        yield 'a list as data' => ["{\"type\":\"a\",{$time},\"data\":[1]}", $data];
        yield 'a string as data' => ["{\"type\":\"a\",{$time},\"data\":\"x\"}", $data];
        yield 'no timestamp' => ['{"type":"a","data":{}}', $iso];
        yield 'Unix seconds' => ['{"type":"a","timestamp":1700000000,"data":{}}', $iso];
        yield 'a space for the T' => ['{"type":"a","timestamp":"2026-12-16 12:00:00Z","data":{}}', $iso];
        yield 'no offset' => ['{"type":"a","timestamp":"2026-12-16T12:00:00","data":{}}', $iso];
        yield 'month 13' => ['{"type":"a","timestamp":"2026-13-16T12:00:00Z","data":{}}', $iso];
        yield 'hour 24' => ['{"type":"a","timestamp":"2026-12-16T24:00:00Z","data":{}}', $iso];
        yield 'a leap second' => ['{"type":"a","timestamp":"2026-12-31T23:59:60Z","data":{}}', $iso];
        yield 'ten fraction digits' => ['{"type":"a","timestamp":"2026-12-16T12:00:00.1234567890Z","data":{}}', $iso];
        yield 'a day February lacks' => ['{"type":"a","timestamp":"2026-02-30T12:00:00Z","data":{}}', InvalidPayloadException::timestampNotADate()];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidPayloads')]
    public function fromPayloadRefusesWhatIsNotAStandardWebhooksMessage(string $payload, InvalidPayloadException $expected): void
    {
        $this->expectExceptionObject($expected);

        WebhookMessage::fromPayload('msg_1', $payload);
    }

    #[Test]
    #[Group('fail-closed')]
    public function fromPayloadChecksTheId(): void
    {
        $this->expectExceptionObject(InvalidIdException::malformed());

        WebhookMessage::fromPayload('msg.1', self::message('ping', [])->payload);
    }

    #[Test]
    #[Group('fail-closed')]
    public function fromPayloadChecksTheSizeBeforeDecoding(): void
    {
        $this->expectExceptionObject(PayloadTooLargeException::beyond(WebhookMessage::MAX_PAYLOAD_BYTES));

        WebhookMessage::fromPayload('msg_1', str_repeat(' ', WebhookMessage::MAX_PAYLOAD_BYTES + 1));
    }

    /** @param array<mixed> $data */
    private static function message(string $type, array $data, string $id = 'msg_1'): WebhookMessage
    {
        return WebhookMessage::create($type, $data, new DateTimeImmutable('2026-12-16 12:00:00 UTC'), $id);
    }
}
