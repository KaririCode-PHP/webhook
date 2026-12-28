<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A signer or a verifier built without a secret.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4121 (WebhookCode::NoSecret). Its
 * private constructor fixes the code; each named constructor states one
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
 * use KaririCode\Webhook\Exception\NoSecretException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\Verifier;
 *
 * try {
 *     new Verifier([]);
 * } catch (NoSecretException $refused) {
 *     assert($refused->errorCode === WebhookCode::NoSecret);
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
final class NoSecretException extends ConfigurationException implements WebhookConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::NoSecret, message: $message, previous: $previous);
    }

    public static function given(): self
    {
        return new self('At least one secret is needed to sign or to verify.');
    }
}
