<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A payload read back that is not a Standard Webhooks message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Validation, code 4104 (WebhookCode::InvalidPayload). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements InvalidMessageException, so a catch of that name
 * takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule, never a URL, a secret, an id or a received value
 * (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Exception\InvalidPayloadException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * try {
 *     WebhookMessage::fromPayload('msg_1', '{');
 * } catch (InvalidPayloadException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidPayload);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class InvalidPayloadException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidPayload, message: $message, previous: $previous);
    }

    public static function notJson(): self
    {
        return new self('The payload is not a Standard Webhooks message: it is not JSON.');
    }

    public static function notAnObject(): self
    {
        return new self('The payload is not a Standard Webhooks message: it is not a JSON object.');
    }

    public static function typeNotAString(): self
    {
        return new self('The payload is not a Standard Webhooks message: the type must be a string such as invoice.paid.');
    }

    public static function dataNotAnObject(): self
    {
        return new self('The payload is not a Standard Webhooks message: the data must be a JSON object.');
    }

    public static function timestampMalformed(): self
    {
        return new self('The payload is not a Standard Webhooks message: the timestamp must be an ISO 8601 date-time such as 2022-11-03T20:26:10.344522Z.');
    }

    public static function timestampNotADate(): self
    {
        return new self('The payload is not a Standard Webhooks message: the timestamp names a date that does not exist.');
    }
}
