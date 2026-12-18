<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\UnauthenticatedException;

/**
 * A received webhook whose v1 signatures match no secret.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Unauthenticated, code 4145
 * (WebhookCode::SignatureMismatch). Its private constructor fixes the code;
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
 * Example: a payload changed after signing throws noSecretMatches().
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class SignatureMismatchException extends UnauthenticatedException implements VerificationFailedException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::SignatureMismatch, message: $message, previous: $previous);
    }

    public static function noSecretMatches(): self
    {
        return new self('No signature matches a secret: the payload, the id, the timestamp or the secret differs from what the sender signed.');
    }
}
