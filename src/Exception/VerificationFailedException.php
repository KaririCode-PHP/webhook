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
 *     try {
 *         $message = $verifier->verify($body, $headers);
 *     } catch (VerificationFailedException) {
 *         return $responses->unauthorized();
 *     }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
interface VerificationFailedException extends WebhookException {}
