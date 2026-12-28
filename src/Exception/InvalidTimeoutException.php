<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A timeout of 0 seconds or less, or above the maximum.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4124 (WebhookCode::InvalidTimeout).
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
 * use KaririCode\Webhook\Core\Delivery\StreamSender;
 * use KaririCode\Webhook\Exception\InvalidTimeoutException;
 *
 * try {
 *     new StreamSender(timeoutSeconds: 0.0);
 * } catch (InvalidTimeoutException $refused) {
 *     assert($refused->maximum === 30.0);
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
final class InvalidTimeoutException extends ConfigurationException implements WebhookConfigurationException
{
    /** The longest timeout, in seconds. */
    public private(set) float $maximum = 0.0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidTimeout, message: $message, previous: $previous);
    }

    public static function outOfRange(float $maximum): self
    {
        $failure = new self("The timeout must be above 0 and at most {$maximum} seconds.");
        $failure->maximum = $maximum;

        return $failure;
    }
}
