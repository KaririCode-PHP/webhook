<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The endpoint answered with a status outside 2xx that asks for nothing
 * special: a redirect, which the sender never follows, a client error or a
 * server error. Standard Webhooks counts it as a failed attempt, so the
 * delivery is retried while the schedule has attempts left.
 *
 *     4180  an unsuccessful status
 *
 * Preconditions: built only through the named constructor; the status is
 * kept.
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
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Exception\DeliveryFailedException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * $sender = new class implements Sender {
 *     public function send(WebhookRequest $request): WebhookResponse
 *     {
 *         return new WebhookResponse(500);
 *     }
 * };
 *
 * $result = new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($result->failure instanceof DeliveryFailedException);
 * assert($result->failure->errorCode === WebhookCode::UnsuccessfulStatus);
 * assert(str_contains($result->failure->getMessage(), 'HTTP 500'));
 * ```
 *
 * References: Standard Webhooks, "Delivery success and failure"; RFC 9110
 * §15; kariricode/exception RuntimeException; ADR-005; ADR-007.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class DeliveryFailedException extends RuntimeException implements WebhookException
{
    private function __construct(string $message, public readonly int $status)
    {
        parent::__construct(errorCode: WebhookCode::UnsuccessfulStatus, message: $message);
    }

    public static function status(int $status): self
    {
        return new self(message: "The endpoint answered HTTP {$status}.", status: $status);
    }
}
