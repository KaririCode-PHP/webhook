<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A request header without a token name, or with a value that is not one
 * line free of control characters.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Validation, code 4105 (WebhookCode::InvalidHeader). Its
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
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Exception\InvalidHeaderException;
 *
 * try {
 *     new WebhookRequest(EndpointUrl::parse('https://example.com'), ['X-Trace' => "a\nb"], '');
 * } catch (InvalidHeaderException $refused) {
 *     assert($refused->header === 'X-Trace');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5
 *
 * @api
 */
final class InvalidHeaderException extends ValidationException implements InvalidMessageException
{
    /** The header that breaks the rule. */
    public private(set) string $header = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidHeader, message: $message, previous: $previous);
    }

    public static function named(string $name): self
    {
        $failure = new self('Header ' . self::quote($name) . ' must have a token name and a value on one line, without control characters.');
        $failure->header = $name;

        return $failure;
    }
}
