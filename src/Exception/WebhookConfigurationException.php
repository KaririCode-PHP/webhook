<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A setting that no delivery or verification can work with: a secret of
 * the wrong form or size, an endpoint or a verifier without a secret, an
 * endpoint URL that is not HTTPS or not well formed, an address range, a
 * timeout, a tolerance or a retry schedule out of bounds, an attempt the
 * schedule does not have, or a CA file that cannot be read. Thrown when the
 * object is built, before anything is sent.
 *
 *     4120–4121  secrets
 *     4122–4123  the endpoint URL and the address ranges
 *     4124–4128  the timeout, the tolerance, the schedule, the attempt,
 *                the CA file
 *
 * Preconditions: built only through the named constructors. Messages never
 * hold a secret, a URL or an address: a webhook URL often carries a token
 * (Specification E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     EndpointUrl::parse('http://hooks.example.com/in');
 *     // [WH_4122] An endpoint URL must be https:// ...
 *
 * References: Standard Webhooks, "Signature scheme" and "Request
 * timeouts"; kariricode/exception ConfigurationException; ADR-001;
 * ADR-004; ADR-005; ADR-007.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class WebhookConfigurationException extends ConfigurationException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidSecret(int $minimum, int $maximum): self
    {
        return new self(WebhookCode::InvalidSecret, "A secret must be whsec_ followed by the base64 of {$minimum} to {$maximum} random bytes.");
    }

    public static function noSecret(): self
    {
        return new self(WebhookCode::NoSecret, 'At least one secret is needed to sign or to verify.');
    }

    public static function invalidUrl(string $rule): self
    {
        return new self(WebhookCode::InvalidUrl, "An endpoint URL must be https:// with a host, an optional port and an optional path and query: {$rule}.");
    }

    public static function invalidRange(): self
    {
        return new self(WebhookCode::InvalidRange, 'An allowed range must be an IPv4 or IPv6 address, optionally followed by /prefix, such as 10.0.0.0/8 or fd00::/8.');
    }

    public static function invalidTimeout(float $maximum): self
    {
        return new self(WebhookCode::InvalidTimeout, "The timeout must be above 0 and at most {$maximum} seconds.");
    }

    public static function invalidTolerance(int $maximum): self
    {
        return new self(WebhookCode::InvalidTolerance, "The tolerance must be 1 to {$maximum} seconds.");
    }

    public static function invalidSchedule(string $rule): self
    {
        return new self(WebhookCode::InvalidSchedule, "The retry schedule is invalid: {$rule}.");
    }

    public static function invalidAttempt(int $attempts): self
    {
        return new self(WebhookCode::InvalidAttempt, "The attempt must be 1 to {$attempts}, the attempts of the retry schedule.");
    }

    public static function invalidCaFile(): self
    {
        return new self(WebhookCode::InvalidCaFile, 'The CA file must be a readable file of PEM certificates.');
    }
}
