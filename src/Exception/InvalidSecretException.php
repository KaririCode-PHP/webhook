<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A secret that is not whsec_ and the base64 of enough random bytes.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4120 (WebhookCode::InvalidSecret).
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
 * use KaririCode\Webhook\Exception\InvalidSecretException;
 * use KaririCode\Webhook\Secret;
 *
 * try {
 *     Secret::fromString('whsec_abc');
 * } catch (InvalidSecretException $refused) {
 *     assert($refused->minimum === 24 && $refused->maximum === 64);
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
final class InvalidSecretException extends ConfigurationException implements WebhookConfigurationException
{
    /** The fewest random bytes a secret holds. */
    public private(set) int $minimum = 0;

    /** The most random bytes a secret holds. */
    public private(set) int $maximum = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidSecret, message: $message, previous: $previous);
    }

    public static function outOfRange(int $minimum, int $maximum): self
    {
        $failure = new self("A secret must be whsec_ followed by the base64 of {$minimum} to {$maximum} random bytes.");
        $failure->minimum = $minimum;
        $failure->maximum = $maximum;

        return $failure;
    }
}
