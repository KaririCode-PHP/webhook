<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\UnauthenticatedException;

/**
 * A signature header without a v1 signature.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Unauthenticated, code 4144
 * (WebhookCode::NoSupportedSignature). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\Webhook\Exception\NoSupportedSignatureException;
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
 * $headers['webhook-signature'] = 'v2,abc';
 *
 * try {
 *     new Verifier([$secret])->verify($message->payload, $headers);
 * } catch (NoSupportedSignatureException $refused) {
 *     assert($refused->errorCode === WebhookCode::NoSupportedSignature);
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
final class NoSupportedSignatureException extends UnauthenticatedException implements VerificationFailedException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::NoSupportedSignature, message: $message, previous: $previous);
    }

    public static function inHeader(): self
    {
        return new self('The signature header holds no v1 signature.');
    }
}
