<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

/**
 * A setting no delivery or verification can work with: a secret, an
 * endpoint URL, an address range, a timeout, a tolerance, a retry schedule,
 * an attempt or a CA file (4120-4128). Thrown when the object is built,
 * before anything is sent.
 *
 * Implemented by InvalidAttemptException, InvalidCaFileException,
 * InvalidRangeException, InvalidScheduleException, InvalidSecretException,
 * InvalidTimeoutException, InvalidToleranceException, InvalidUrlException,
 * NoSecretException. Since 3.0.0 it is an interface: each failure is its
 * own final class (ADR-008), and a catch of this name keeps working.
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
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\Exception\WebhookConfigurationException;
 *
 * try {
 *     EndpointUrl::parse('ftp://hooks.example.com');
 * } catch (WebhookConfigurationException $refused) {
 *     assert($refused->errorCode === WebhookCode::InvalidUrl);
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
interface WebhookConfigurationException extends WebhookException {}
