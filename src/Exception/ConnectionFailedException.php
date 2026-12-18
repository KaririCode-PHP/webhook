<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

/**
 * A request that did not reach the endpoint, or whose answer did not come
 * back (4161-4164); another attempt may succeed.
 *
 * Implemented by ConnectFailedException, ConnectionLostException,
 * TlsFailedException, UnresolvedHostException. Since 3.0.0 it is an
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
 *         $sender->send($request);
 *     } catch (ConnectionFailedException) {
 *         $outbox->retryLater($request);
 *     }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112
 *
 * @api
 */
interface ConnectionFailedException extends WebhookException {}
