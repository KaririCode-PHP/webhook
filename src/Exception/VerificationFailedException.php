<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

/**
 * A received webhook that cannot be shown to come from the sender
 * (4140-4145): refuse the request, with no side effect.
 *
 * Implemented by MalformedHeaderException, MissingHeaderException,
 * NoSupportedSignatureException, SignatureMismatchException,
 * TimestampTooNewException, TimestampTooOldException. Since 3.0.0 it is an
 * interface: each failure is its own final class (ADR-008), and a catch of
 * this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface; no state.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Exception\VerificationFailedException;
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
 *     new Verifier([$secret])->verify('{}', $headers);
 * } catch (VerificationFailedException $refused) {
 *     assert($refused->errorCode === WebhookCode::SignatureMismatch);   // answer 401
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
interface VerificationFailedException extends WebhookException {}
