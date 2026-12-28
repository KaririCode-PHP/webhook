<?php

declare(strict_types=1);

namespace KaririCode\Webhook;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\InvalidMessageException;

/**
 * A received webhook whose signature and timestamp the verifier accepted:
 * the id, which the application uses to drop a delivery it already handled,
 * the time of the attempt, and the raw payload. message() reads the payload
 * as a Standard Webhooks message; a sender with a payload of its own leaves
 * the decoding to the application.
 *
 * Preconditions: built by Verifier::verify(), or by a test.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Signer;
 * use KaririCode\Webhook\Verifier;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $secret = Secret::generate();
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $headers = new Signer()->headers($message, new DateTimeImmutable(), $secret);
 *
 * $webhook = new Verifier([$secret])->verify($message->payload, $headers);
 *
 * assert($webhook->id === $message->id);   // the key to drop a repeated delivery
 * assert($webhook->message()->data === ['invoice' => 'inv_1042']);
 * ```
 *
 * References: Standard Webhooks, "Verifying signatures" and "Payload
 * structure"; ADR-003.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class VerifiedWebhook
{
    /**
     * @param string $id the webhook-id header: the same on every attempt
     * @param DateTimeImmutable $sentAt the webhook-timestamp header, in UTC: the time of this attempt
     * @param string $payload the raw request body
     */
    public function __construct(public string $id, public DateTimeImmutable $sentAt, public string $payload) {}

    /**
     * The payload as a Standard Webhooks message.
     *
     * @throws InvalidMessageException when the payload is not one
     */
    public function message(): WebhookMessage
    {
        return WebhookMessage::fromPayload($this->id, $this->payload);
    }
}
