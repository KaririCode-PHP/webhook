<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * Data that does not encode as a JSON object.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Validation, code 4102 (WebhookCode::InvalidData). Its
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
 * use KaririCode\Webhook\Exception\InvalidDataException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * try {
 *     WebhookMessage::create('invoice.paid', [1, 2], new DateTimeImmutable());
 * } catch (InvalidDataException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidData);   // a list, not an object
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259#section-4
 *
 * @api
 */
final class InvalidDataException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidData, message: $message, previous: $previous);
    }

    public static function notAnObject(): self
    {
        return new self('The data must encode as a JSON object: a list is not an object.');
    }

    public static function notEncodable(\JsonException $previous): self
    {
        return new self('The data must encode as a JSON object: JSON cannot encode it.', $previous);
    }
}
