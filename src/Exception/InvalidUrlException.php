<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * An endpoint URL that is not https:// with a host, an optional port and an
 * optional path and query.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4122 (WebhookCode::InvalidUrl). Its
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
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Exception\InvalidUrlException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * try {
 *     EndpointUrl::parse('http://hooks.example.com/in');
 * } catch (InvalidUrlException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidUrl);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3
 *
 * @api
 */
final class InvalidUrlException extends ConfigurationException implements WebhookConfigurationException
{
    /** The most bytes a URL may take, for tooLong(). */
    public private(set) ?int $maximum = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidUrl, message: $message, previous: $previous);
    }

    public static function tooLong(int $maximum): self
    {
        $failure = new self("An endpoint URL must be https:// with a host, an optional port and an optional path and query: it is longer than {$maximum} bytes.");
        $failure->maximum = $maximum;

        return $failure;
    }

    public static function notHttps(): self
    {
        return new self('An endpoint URL must be https:// with a host, an optional port and an optional path and query: the scheme must be https.');
    }

    public static function holdsCredentials(): self
    {
        return new self('An endpoint URL must be https:// with a host, an optional port and an optional path and query: it must not hold credentials.');
    }

    public static function malformedPathOrQuery(): self
    {
        return new self('An endpoint URL must be https:// with a host, an optional port and an optional path and query: the path and the query must be printable ASCII with valid percent-encoding, without a fragment.');
    }

    public static function malformedHost(): self
    {
        return new self('An endpoint URL must be https:// with a host, an optional port and an optional path and query: the host must be a DNS name or an IP address.');
    }

    public static function portOutOfRange(): self
    {
        return new self('An endpoint URL must be https:// with a host, an optional port and an optional path and query: the port must be 1 to 65535.');
    }
}
