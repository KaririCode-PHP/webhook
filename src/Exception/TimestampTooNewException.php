<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\UnauthenticatedException;

/**
 * A received webhook whose timestamp is further in the future than the
 * tolerance.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Unauthenticated, code 4143
 * (WebhookCode::TimestampTooNew). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * VerificationFailedException, so a catch of that name takes it with the
 * other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule, never a URL, a secret, an id or a received value
 * (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example: a timestamp an hour ahead with a tolerance of 300 seconds throws
 * beyond(300).
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class TimestampTooNewException extends UnauthenticatedException implements VerificationFailedException
{
    /** The tolerance, in seconds. */
    public private(set) int $tolerance = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::TimestampTooNew, message: $message, previous: $previous);
    }

    public static function beyond(int $tolerance): self
    {
        $failure = new self("The webhook timestamp is more than {$tolerance} seconds in the future.");
        $failure->tolerance = $tolerance;

        return $failure;
    }
}
