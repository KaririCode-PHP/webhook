<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A CA file that is not a readable file of PEM certificates.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4128 (WebhookCode::InvalidCaFile).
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
 * use KaririCode\Webhook\Exception\InvalidCaFileException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * try {
 *     new StreamSender(caFile: '/nowhere.pem');
 * } catch (InvalidCaFileException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidCaFile);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.php.net/manual/en/context.ssl.php
 *
 * @api
 */
final class InvalidCaFileException extends ConfigurationException implements WebhookConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidCaFile, message: $message, previous: $previous);
    }

    public static function unreadable(): self
    {
        return new self('The CA file must be a readable file of PEM certificates.');
    }
}
