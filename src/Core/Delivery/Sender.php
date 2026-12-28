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
 * Preconditions: Dispatcher checks only the form of the URL. The guard
 * against internal addresses is in StreamSender, so an implementation gets
 * a URL whose host nobody resolved or checked, and guards it itself: it
 * refuses addresses that are not public unless its policy allows them,
 * connects to the address it checked, never follows redirects, verifies
 * TLS, and bounds the attempt with a deadline (ADR-004). A proxy that does
 * the connecting does the same checks.
 *
 * Thread-safety: an implementation states its own.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\Dispatcher;
 * use KaririCode\Webhook\Core\Delivery\Endpoint;
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * $sender = new class implements Sender {
 *     public ?WebhookRequest $sent = null;   // an egress proxy would transmit it
 *
 *     public function send(WebhookRequest $request): WebhookResponse
 *     {
 *         $this->sent = $request;
 *         return new WebhookResponse(200);
 *     }
 * };
 * new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($sender->sent?->body === $message->payload);
 * ```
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
