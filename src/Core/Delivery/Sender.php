<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\AddressRejectedException;
use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\HttpProtocolException;

/**
 * Transmits one attempt and returns the endpoint's answer: StreamSender
 * over PHP sockets, or an application's own, such as one that goes through
 * an egress proxy. Any answer is returned, whatever its status; only a
 * request that got no answer throws.
 *
 * Preconditions: an implementation never follows redirects, refuses
 * addresses that are not public unless its policy allows them, verifies
 * TLS, and bounds the attempt with a deadline (ADR-004).
 *
 * Thread-safety: an implementation states its own.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 *     $dispatcher = new Dispatcher(new StreamSender(new AddressPolicy('10.20.0.0/16')));
 *
 * References: Standard Webhooks, "Delivery success and failure", "Request
 * timeouts" and "Server side request forgery (SSRF)"; ADR-004.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
interface Sender
{
    /**
     * @throws AddressRejectedException when the endpoint's address is refused
     * @throws ConnectionFailedException when the request does not reach the endpoint
     * @throws DeliveryTimeoutException when the attempt runs out of time
     * @throws HttpProtocolException when the answer is not a readable HTTP response
     */
    public function send(WebhookRequest $request): WebhookResponse;
}
