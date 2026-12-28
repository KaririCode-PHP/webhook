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
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Exception\SignatureMismatchException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Signer;
 * use KaririCode\Webhook\Verifier;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $secret = Secret::generate();
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $headers = new Signer()->headers($message, new DateTimeImmutable(), $secret);
 *
 * try {
 *     new Verifier([$secret])->verify(str_replace('1042', '9999', $message->payload), $headers);
 * } catch (SignatureMismatchException $refused) {
 *     assert($refused->errorCode === WebhookCode::SignatureMismatch);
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
