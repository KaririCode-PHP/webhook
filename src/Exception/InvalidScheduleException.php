<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A retry schedule with a delay or a jitter out of bounds.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4126 (WebhookCode::InvalidSchedule).
 * Its private constructor fixes the code; each named constructor states one
 * rule. It implements WebhookConfigurationException, so a catch of that
 * name takes it with the other failures of its block.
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
 * use KaririCode\Webhook\Core\Delivery\RetrySchedule;
 * use KaririCode\Webhook\Exception\InvalidScheduleException;
 *
 * try {
 *     new RetrySchedule([0]);
 * } catch (InvalidScheduleException $refused) {
 *     assert($refused->maximum === 604_800);   // a week, in seconds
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
final class InvalidScheduleException extends ConfigurationException implements WebhookConfigurationException
{
    /** The upper bound the delay, in seconds, or the jitter, in percent, broke. */
    public private(set) int $maximum = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidSchedule, message: $message, previous: $previous);
    }

    public static function delayOutOfRange(int $maximum): self
    {
        $failure = new self("The retry schedule is invalid: each delay must be 1 to {$maximum} seconds.");
        $failure->maximum = $maximum;

        return $failure;
    }

    public static function jitterOutOfRange(int $maximum): self
    {
        $failure = new self("The retry schedule is invalid: the jitter must be 0 to {$maximum} percent.");
        $failure->maximum = $maximum;

        return $failure;
    }
}
