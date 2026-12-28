<?php

declare(strict_types=1);

namespace KaririCode\Webhook;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\InvalidToleranceException;
use KaririCode\Webhook\Exception\MalformedHeaderException;
use KaririCode\Webhook\Exception\MissingHeaderException;
use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Exception\NoSupportedSignatureException;
use KaririCode\Webhook\Exception\SignatureMismatchException;
use KaririCode\Webhook\Exception\TimestampTooNewException;
use KaririCode\Webhook\Exception\TimestampTooOldException;
use KaririCode\Webhook\Exception\VerificationFailedException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use Psr\Clock\ClockInterface;

/**
 * Checks that a received webhook comes from its sender, before the
 * application acts on it: the three webhook headers are present and well
 * formed, the timestamp is within the tolerance of the clock, and one v1
 * signature of the header matches the HMAC-SHA256 of id.timestamp.payload
 * under one of the secrets. Comparisons take constant time; entries of
 * another version or without a comma are skipped, as the reference
 * libraries do.
 *
 * The payload is the raw request body, byte for byte: a body decoded and
 * encoded again no longer matches. Verification does not read the payload;
 * VerifiedWebhook::message() does, for senders that use the Standard
 * Webhooks payload.
 *
 * Preconditions: at least one secret, two while the endpoint's secret is
 * rotated; a tolerance of 1 to 3600 seconds, 300 by default. Header names
 * match without regard to case; a value may be a string or a list of
 * strings, as PSR-7 getHeaders() gives them, and the first one counts.
 *
 * Thread-safety: immutable; verify() keeps no state, so the application
 * deduplicates by the id it returns.
 *
 * Side effects: reads the clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Signer;
 * use KaririCode\Webhook\Verifier;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $secret = Secret::generate();
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $headers = new Signer()->headers($message, new DateTimeImmutable(), $secret);
 *
 * // in a controller: the raw request body and the request headers
 * $webhook = new Verifier([$secret])->verify($message->payload, $headers);
 *
 * assert($webhook->message()->type === 'invoice.paid');
 * ```
 *
 * References: Standard Webhooks, "Verifying signatures"; the reference PHP
 * library (tolerance of 5 minutes); RFC 2104; OWASP ASVS 5.0 V11.2.4;
 * ADR-003.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class Verifier
{
    public const int DEFAULT_TOLERANCE = 300;

    public const int MAX_TOLERANCE = 3600;

    /** The longest webhook header value read, in bytes. */
    public const int MAX_HEADER_BYTES = 8192;

    private const string TIMESTAMP = '/\A(?:0|[1-9]\d{0,18})\z/';

    /** @var non-empty-list<Secret> */
    private array $secrets;

    /**
     * @param list<Secret> $secrets the endpoint's secrets, the current one first
     *
     * @throws WebhookConfigurationException when no secret is given or the tolerance is out of bounds
     */
    public function __construct(array $secrets, private ClockInterface $clock = new SystemClock(), private int $toleranceSeconds = self::DEFAULT_TOLERANCE)
    {
        if ($secrets === []) {
            throw NoSecretException::given();
        }

        if ($toleranceSeconds < 1 || $toleranceSeconds > self::MAX_TOLERANCE) {
            throw InvalidToleranceException::outOfRange(self::MAX_TOLERANCE);
        }

        $this->secrets = $secrets;
    }

    /**
     * @param string $payload the raw request body
     * @param array<array-key, mixed> $headers the request headers, name => value or list of values
     *
     * @throws VerificationFailedException when the webhook cannot be shown to come from the sender
     */
    public function verify(string $payload, array $headers): VerifiedWebhook
    {
        $fields = self::fields($headers);
        $id = self::header($fields, 'webhook-id');
        $timestamp = self::header($fields, 'webhook-timestamp');
        $signatures = self::header($fields, 'webhook-signature');

        if (preg_match(WebhookMessage::ID_PATTERN, $id) !== 1) {
            throw MalformedHeaderException::named('webhook-id');
        }

        $sent = $this->checkTimestamp($timestamp);
        $this->checkSignatures($id . '.' . $timestamp . '.' . $payload, $signatures);

        return new VerifiedWebhook(id: $id, sentAt: $sent, payload: $payload);
    }

    /**
     * The webhook headers, by lower-case name, each with its first value.
     *
     * @param array<array-key, mixed> $headers
     *
     * @return array<string, string>
     */
    private static function fields(array $headers): array
    {
        $fields = [];

        foreach (array_keys($headers) as $name) {
            $value = self::first($headers[$name]);

            if (is_string($name) && $value !== null) {
                $fields[strtolower($name)] ??= $value;
            }
        }

        return $fields;
    }

    /** A header's value: the string, or the first of a list of them. */
    private static function first(mixed $value): ?string
    {
        return is_array($value) ? self::text(reset($value)) : self::text($value);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string, string> $fields
     *
     * @throws VerificationFailedException
     */
    private static function header(array $fields, string $name): string
    {
        $value = $fields[$name] ?? null;

        if ($value === null) {
            throw MissingHeaderException::named($name);
        }

        if (strlen($value) > self::MAX_HEADER_BYTES) {
            throw MalformedHeaderException::named($name);
        }

        return $value;
    }

    /** @throws VerificationFailedException */
    private function checkTimestamp(string $timestamp): DateTimeImmutable
    {
        $seconds = preg_match(self::TIMESTAMP, $timestamp) === 1 ? filter_var($timestamp, FILTER_VALIDATE_INT) : false;

        if ($seconds === false) {
            throw MalformedHeaderException::named('webhook-timestamp');
        }

        $now = $this->clock->now()->getTimestamp();

        if ($seconds < $now - $this->toleranceSeconds) {
            throw TimestampTooOldException::beyond($this->toleranceSeconds);
        }

        if ($seconds > $now + $this->toleranceSeconds) {
            throw TimestampTooNewException::beyond($this->toleranceSeconds);
        }

        return new DateTimeImmutable('@' . $seconds);
    }

    /** @throws VerificationFailedException */
    private function checkSignatures(string $content, string $header): void
    {
        $expected = array_map(static fn(Secret $secret): string => $secret->sign($content), $this->secrets);
        $versioned = false;

        foreach (explode(' ', $header) as $entry) {
            $parts = explode(',', $entry, 2);
            $signature = $parts[1] ?? '';

            if ($parts[0] !== 'v1') {
                continue;
            }

            $versioned = true;

            foreach ($expected as $candidate) {
                if (hash_equals($candidate, $signature)) {
                    return;
                }
            }
        }

        throw $versioned ? SignatureMismatchException::noSecretMatches() : NoSupportedSignatureException::inHeader();
    }
}
