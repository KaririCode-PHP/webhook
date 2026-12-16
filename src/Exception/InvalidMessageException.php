<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A message, a payload read back or a request that breaks a rule of the
 * wire contract: the id or the type has the wrong form, the data does not
 * encode as a JSON object, the payload is too large or is not a Standard
 * Webhooks message, or a request header could split the request. Thrown
 * before any byte leaves the process, so a corrected value succeeds.
 *
 *     4100–4104  the id, the type, the data, the size, a payload read back
 *     4105       a request header
 *
 * Preconditions: built only through the named constructors. Messages state
 * the rule, never the rejected value: an id, a type or the data may carry
 * personal data (Specification E-047). A header name, which the code
 * chooses, is quoted.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new WebhookMessage('msg.1', 'invoice.paid', $now, []);
 *     // [WH_4100] A message id must be 1 to 256 printable ASCII characters ...
 *
 * References: Standard Webhooks, "Payload structure" and "Signature scheme";
 * kariricode/exception ValidationException; ADR-002; ADR-007.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class InvalidMessageException extends ValidationException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidId(): self
    {
        return new self(WebhookCode::InvalidId, 'A message id must be 1 to 256 printable ASCII characters without spaces or dots: the dot separates the parts of the signed content.');
    }

    public static function invalidType(): self
    {
        return new self(WebhookCode::InvalidType, 'A message type must be 1 to 128 characters of dot-separated segments of letters, digits, underscores and hyphens, such as invoice.paid.');
    }

    public static function invalidData(string $reason): self
    {
        return new self(WebhookCode::InvalidData, "The data must encode as a JSON object: {$reason}.");
    }

    public static function payloadTooLarge(int $limit): self
    {
        return new self(WebhookCode::PayloadTooLarge, "The payload exceeds {$limit} bytes; send a link to large content instead.");
    }

    public static function invalidPayload(string $rule): self
    {
        return new self(WebhookCode::InvalidPayload, "The payload is not a Standard Webhooks message: {$rule}.");
    }

    public static function invalidHeader(string $name): self
    {
        return new self(WebhookCode::InvalidHeader, 'Header ' . self::quote($name) . ' must have a token name and a value on one line, without control characters.');
    }
}
