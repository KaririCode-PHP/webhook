<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A message id outside 1 to 256 printable ASCII characters, or with a space
 * or a dot.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Validation, code 4100 (WebhookCode::InvalidId). Its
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
 * use KaririCode\Webhook\Exception\InvalidIdException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * try {
 *     WebhookMessage::create('invoice.paid', [], new DateTimeImmutable(), id: 'msg.1');
 * } catch (InvalidIdException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidId);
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
final class InvalidIdException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidId, message: $message, previous: $previous);
    }

    public static function malformed(): self
    {
        return new self('A message id must be 1 to 256 printable ASCII characters without spaces or dots: the dot separates the parts of the signed content.');
    }
}
