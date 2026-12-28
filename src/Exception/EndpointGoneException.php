<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\NotFoundException;

/**
 * The endpoint answered 410 Gone: it no longer accepts webhooks. Standard
 * Webhooks asks the sender to disable the endpoint and stop sending to it,
 * so the delivery is not retried.
 *
 *     4182  an endpoint that is gone
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\Dispatcher;
 * use KaririCode\Webhook\Core\Delivery\Endpoint;
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\Outcome;
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Exception\EndpointGoneException;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * $sender = new class implements Sender {
 *     public function send(WebhookRequest $request): WebhookResponse
 *     {
 *         return new WebhookResponse(410);
 *     }
 * };
 *
 * $result = new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($result->outcome === Outcome::EndpointGone);   // disable the endpoint
 * assert($result->failure instanceof EndpointGoneException);
 * ```
 *
 * References: Standard Webhooks, "Delivery success and failure"; RFC 9110
 * §15.5.11; kariricode/exception NotFoundException; ADR-005; ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.5.11
 *
 * @api
 */
final class EndpointGoneException extends NotFoundException implements WebhookException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: WebhookCode::EndpointGone, message: $message);
    }

    public static function gone(): self
    {
        return new self('The endpoint answered HTTP 410 Gone: disable it and stop sending.');
    }
}
