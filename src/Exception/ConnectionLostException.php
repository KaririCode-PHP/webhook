<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A connection the endpoint closed before the response head.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Runtime, code 4164 (WebhookCode::ConnectionLost). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements ConnectionFailedException, so a catch of that name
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
 * Example: an endpoint that closes the socket after the body throws
 * beforeResponse().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-9.6
 *
 * @api
 */
final class ConnectionLostException extends RuntimeException implements ConnectionFailedException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::ConnectionLost, message: $message, previous: $previous);
    }

    public static function beforeResponse(): self
    {
        return new self('The endpoint closed the connection before the response head.');
    }
}
