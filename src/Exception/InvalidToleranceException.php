<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A tolerance for timestamps below 1 second or above the maximum.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4125
 * (WebhookCode::InvalidTolerance). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * WebhookConfigurationException, so a catch of that name takes it with the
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
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Exception\InvalidToleranceException;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Verifier;
 *
 * try {
 *     new Verifier([Secret::generate()], toleranceSeconds: 0);
 * } catch (InvalidToleranceException $refused) {
 *     assert($refused->maximum === 3600);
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
final class InvalidToleranceException extends ConfigurationException implements WebhookConfigurationException
{
    /** The longest tolerance, in seconds. */
    public private(set) int $maximum = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidTolerance, message: $message, previous: $previous);
    }

    public static function outOfRange(int $maximum): self
    {
        $failure = new self("The tolerance must be 1 to {$maximum} seconds.");
        $failure->maximum = $maximum;

        return $failure;
    }
}
