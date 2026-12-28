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
 * ```php
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\StreamSender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Network\AddressPolicy;
 * use KaririCode\Webhook\Exception\ConnectionFailedException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * $server = stream_socket_server('tcp://127.0.0.1:0');
 * $url = EndpointUrl::parse('https://' . stream_socket_get_name($server, false) . '/in');
 * fclose($server);
 * $sender = new StreamSender(new AddressPolicy('127.0.0.0/8'));
 *
 * try {
 *     $sender->send(new WebhookRequest($url, [], '{}'));
 * } catch (ConnectionFailedException $refused) {
 *     assert($refused->errorCode === WebhookCode::ConnectFailed);   // worth another attempt
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112
 *
 * @api
 */
interface ConnectionFailedException extends WebhookException {}
