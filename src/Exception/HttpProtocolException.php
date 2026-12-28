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
 * ```php
 * use KaririCode\Webhook\Core\Delivery\Dispatcher;
 * use KaririCode\Webhook\Core\Delivery\Endpoint;
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Exception\HttpProtocolException;
 * use KaririCode\Webhook\Exception\MalformedResponseException;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * // stands for an HTTPS endpoint that misbehaves
 * $sender = new class implements Sender {
 *     public function send(WebhookRequest $request): WebhookResponse
 *     {
 *         throw MalformedResponseException::statusLine();
 *     }
 * };
 *
 * $result = new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($result->failure instanceof HttpProtocolException);   // flag the endpoint
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112
 *
 * @api
 */
interface HttpProtocolException extends WebhookException {}
