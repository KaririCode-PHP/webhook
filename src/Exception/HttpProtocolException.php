<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

/**
 * A response that breaks HTTP/1.1 or is too large to read (4166-4167).
 *
 * Implemented by MalformedResponseException, ResponseTooLargeException.
 * Since 3.0.0 it is an interface: each failure is its own final class
 * (ADR-008), and a catch of this name keeps working.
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
 *         $sender->send($request);
 *     } catch (HttpProtocolException) {
 *         $endpoints->flag($endpoint);
 *     }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112
 *
 * @api
 */
interface HttpProtocolException extends WebhookException {}
