<?php

declare(strict_types=1);

namespace KaririCode\Webhook;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use KaririCode\Webhook\Exception\InvalidDataException;
use KaririCode\Webhook\Exception\InvalidIdException;
use KaririCode\Webhook\Exception\InvalidMessageException;
use KaririCode\Webhook\Exception\InvalidPayloadException;
use KaririCode\Webhook\Exception\InvalidTypeException;
use KaririCode\Webhook\Exception\PayloadTooLargeException;
use stdClass;

/**
 * One event as Standard Webhooks carries it: an id that stays the same on
 * every attempt, a type such as invoice.paid, the time of the event and its
 * data. The JSON payload is encoded once, when the message is built, so the
 * bytes that are signed are the bytes that are sent on every attempt.
 *
 * The payload reads {"type": ..., "timestamp": ..., "data": {...}}, with the
 * timestamp in UTC as 2022-11-03T20:26:10.344522Z.
 *
 * Preconditions: the id is 1 to 256 printable ASCII characters without
 * spaces or dots, since the dot separates the parts of the signed content;
 * the type is 1 to 128 characters of dot-separated segments of letters,
 * digits, underscores and hyphens; the data encodes as a JSON object; the
 * payload is at most 1 MiB, the guidance being well under 20 KB.
 *
 * Thread-safety: immutable. The data keeps the values it was given; the
 * payload, which is what is signed and sent, never changes.
 *
 * Side effects: create() without an id reads 16 random bytes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $at = new DateTimeImmutable('2026-12-16T12:00:00Z');
 *
 * $message = WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1042'], $at, id: 'msg_1');
 *
 * assert(str_starts_with($message->payload, '{"type":"invoice.paid",'));
 * $read = WebhookMessage::fromPayload('msg_1', $message->payload);
 * assert($read->data === ['invoice' => 'inv_1042']);
 * ```
 *
 * References: Standard Webhooks, "Payload structure", "Payload size" and
 * "Signature scheme"; RFC 8259; RFC 3339; ADR-002.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class WebhookMessage
{
    /** The largest payload a message carries: 1 MiB. */
    public const int MAX_PAYLOAD_BYTES = 1_048_576;

    /** Printable ASCII but the space and the dot (ADR-002). */
    public const string ID_PATTERN = '/\A[\x21-\x2D\x2F-\x7E]{1,256}\z/';

    private const string TYPE_PATTERN = '/\A(?=.{1,128}\z)[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z/';

    private const string DATE_TIME = '/\A(?<date>\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01]))T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,9})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/i';

    private const string FORMAT = 'Y-m-d\TH:i:s.u\Z';

    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param array<mixed> $data the event data: a JSON object, its numeric keys as PHP keeps them, as integers
     * @param string $payload the JSON body, signed and sent byte for byte
     */
    private function __construct(
        public string $id,
        public string $type,
        public DateTimeImmutable $timestamp,
        public array $data,
        public string $payload,
    ) {}

    /**
     * A message for an event, with the payload encoded now.
     *
     * @param array<mixed> $data the event data: a JSON object, so keys and not a list
     * @param string|null $id the id, such as an outbox row's; null draws msg_ and 32 random hex digits
     *
     * @throws InvalidMessageException when the id, the type or the data breaks a rule, or the payload is too large
     */
    public static function create(string $type, array $data, DateTimeImmutable $timestamp, ?string $id = null): self
    {
        $id ??= 'msg_' . bin2hex(random_bytes(16));
        self::checkId($id);
        self::checkType($type);

        if ($data !== [] && array_is_list($data)) {
            throw InvalidDataException::notAnObject();
        }

        $utc = $timestamp->setTimezone(new DateTimeZone('UTC'));

        try {
            $payload = json_encode(['type' => $type, 'timestamp' => $utc->format(self::FORMAT), 'data' => $data === [] ? new stdClass() : $data], self::JSON);
        } catch (JsonException $e) {
            throw InvalidDataException::notEncodable($e);
        }

        self::checkSize($payload);

        return new self(id: $id, type: $type, timestamp: $utc, data: $data, payload: $payload);
    }

    /**
     * A message read back from a payload a sender built, such as the body of a verified webhook or a stored attempt.
     *
     * @throws InvalidMessageException when the id breaks its rule, or the payload is too large or is not a Standard Webhooks message
     */
    public static function fromPayload(string $id, string $payload): self
    {
        self::checkId($id);
        self::checkSize($payload);
        $decoded = self::decode($payload);
        $type = self::text($decoded['type'] ?? null);
        $data = self::map($decoded['data'] ?? null);

        if ($type === null || preg_match(self::TYPE_PATTERN, $type) !== 1) {
            throw InvalidPayloadException::typeNotAString();
        }

        if ($data === null) {
            throw InvalidPayloadException::dataNotAnObject();
        }

        return new self(id: $id, type: $type, timestamp: self::dateTime($decoded['timestamp'] ?? null), data: $data, payload: $payload);
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidMessageException when the payload is not a JSON object
     */
    private static function decode(string $payload): array
    {
        try {
            return self::object(json_decode($payload, true, flags: JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            throw InvalidPayloadException::notJson();
        }
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidMessageException
     */
    private static function object(mixed $value): array
    {
        return is_array($value) ? $value : throw InvalidPayloadException::notAnObject();
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @return array<mixed>|null a JSON object, decoded as an array, or null for anything else */
    private static function map(mixed $value): ?array
    {
        return is_array($value) && ($value === [] || !array_is_list($value)) ? $value : null;
    }

    /** @throws InvalidMessageException */
    private static function checkId(string $id): void
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw InvalidIdException::malformed();
        }
    }

    /** @throws InvalidMessageException */
    private static function checkType(string $type): void
    {
        if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
            throw InvalidTypeException::malformed();
        }
    }

    /** @throws InvalidMessageException */
    private static function checkSize(string $payload): void
    {
        if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            throw PayloadTooLargeException::beyond(self::MAX_PAYLOAD_BYTES);
        }
    }

    /**
     * An RFC 3339 date-time with a calendar date that exists, in UTC.
     *
     * @throws InvalidMessageException
     */
    private static function dateTime(mixed $value): DateTimeImmutable
    {
        if (!is_string($value) || preg_match(self::DATE_TIME, $value, $match) !== 1) {
            throw InvalidPayloadException::timestampMalformed();
        }

        $parsed = new DateTimeImmutable($value);

        if ($parsed->format('Y-m-d') !== $match['date']) {
            throw InvalidPayloadException::timestampNotADate();
        }

        return $parsed->setTimezone(new DateTimeZone('UTC'));
    }
}
