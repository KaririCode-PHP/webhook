<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

/**
 * A message, a payload read back or a request header that breaks a rule of
 * the wire contract (4100-4105); thrown before any byte leaves the process,
 * so a corrected value succeeds.
 *
 * Implemented by InvalidDataException, InvalidHeaderException,
 * InvalidIdException, InvalidPayloadException, InvalidTypeException,
 * PayloadTooLargeException. Since 3.0.0 it is an interface: each failure is
 * its own final class (ADR-008), and a catch of this name keeps working.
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
 * use KaririCode\Webhook\Exception\InvalidMessageException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * try {
 *     WebhookMessage::create('invoice paid', [], new DateTimeImmutable());
 * } catch (InvalidMessageException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidType);   // fix the value and resend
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
interface InvalidMessageException extends WebhookException {}
