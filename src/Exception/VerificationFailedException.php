<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\UnauthenticatedException;

/**
 * A received webhook that cannot be shown to come from the sender: a
 * webhook header is missing or malformed, the timestamp is outside the
 * tolerance, the signature header holds no v1 signature, or no v1
 * signature matches a secret. The request must be refused, with no side
 * effect; the sender retries what it believes it delivered.
 *
 *     4140–4141  a missing or malformed header
 *     4142–4143  a timestamp too old or too new
 *     4144–4145  no supported signature, no matching signature
 *
 * Preconditions: built only through the named constructors. Messages name
 * the header, which the code chooses, never a received value or a secret.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $verifier->verify($body, ['webhook-id' => 'msg_1']);
 *     // [WH_4140] Header "webhook-timestamp" is missing.
 *
 * References: Standard Webhooks, "Verifying signatures"; kariricode/exception
 * UnauthenticatedException; ADR-003; ADR-007.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class VerificationFailedException extends UnauthenticatedException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function missingHeader(string $name): self
    {
        return new self(WebhookCode::MissingHeader, 'Header ' . self::quote($name) . ' is missing.');
    }

    public static function malformedHeader(string $name): self
    {
        return new self(WebhookCode::MalformedHeader, 'Header ' . self::quote($name) . ' is malformed.');
    }

    public static function timestampTooOld(int $tolerance): self
    {
        return new self(WebhookCode::TimestampTooOld, "The webhook timestamp is more than {$tolerance} seconds in the past.");
    }

    public static function timestampTooNew(int $tolerance): self
    {
        return new self(WebhookCode::TimestampTooNew, "The webhook timestamp is more than {$tolerance} seconds in the future.");
    }

    public static function noSupportedSignature(): self
    {
        return new self(WebhookCode::NoSupportedSignature, 'The signature header holds no v1 signature.');
    }

    public static function signatureMismatch(): self
    {
        return new self(WebhookCode::SignatureMismatch, 'No signature matches a secret: the payload, the id, the timestamp or the secret differs from what the sender signed.');
    }
}
