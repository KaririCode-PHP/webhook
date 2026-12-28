<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A message type that is not 1 to 128 characters of dot-separated segments.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Validation, code 4101 (WebhookCode::InvalidType). Its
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
 * use KaririCode\Webhook\Exception\InvalidTypeException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * try {
 *     WebhookMessage::create('invoice paid', [], new DateTimeImmutable());
 * } catch (InvalidTypeException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidType);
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
final class InvalidTypeException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidType, message: $message, previous: $previous);
    }

    public static function malformed(): self
    {
        return new self('A message type must be 1 to 128 characters of dot-separated segments of letters, digits, underscores and hyphens, such as invoice.paid.');
    }
}
