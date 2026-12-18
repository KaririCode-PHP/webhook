<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\UnauthenticatedException;

/**
 * A received webhook without one of its headers.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Unauthenticated, code 4140 (WebhookCode::MissingHeader).
 * Its private constructor fixes the code; each named constructor states one
 * rule. It implements VerificationFailedException, so a catch of that name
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
 * Example: a request without webhook-timestamp throws
 * named('webhook-timestamp').
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class MissingHeaderException extends UnauthenticatedException implements VerificationFailedException
{
    /** The missing header. */
    public private(set) string $header = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::MissingHeader, message: $message, previous: $previous);
    }

    public static function named(string $name): self
    {
        $failure = new self('Header ' . self::quote($name) . ' is missing.');
        $failure->header = $name;

        return $failure;
    }
}
