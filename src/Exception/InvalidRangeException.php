<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * An allowed address range that is not an IPv4 or IPv6 address with an
 * optional /prefix.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4123 (WebhookCode::InvalidRange).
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
 * use KaririCode\Webhook\Core\Network\AddressPolicy;
 * use KaririCode\Webhook\Exception\InvalidRangeException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * try {
 *     new AddressPolicy('10.0.0.0/33');
 * } catch (InvalidRangeException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidRange);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4632#section-3.1
 *
 * @api
 */
final class InvalidRangeException extends ConfigurationException implements WebhookConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidRange, message: $message, previous: $previous);
    }

    public static function malformed(): self
    {
        return new self('An allowed range must be an IPv4 or IPv6 address, optionally followed by /prefix, such as 10.0.0.0/8 or fd00::/8.');
    }
}
