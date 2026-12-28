<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\WebhookException;

/**
 * The record of one attempt: its outcome, its number, the status the
 * endpoint answered, when to try again, and the failure, if any, with its
 * code for the log. Every outcome but Delivered carries a failure.
 *
 * Preconditions: built through the named constructors, one per outcome.
 *
 * Thread-safety: immutable.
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
 * assert($result->outcome === Outcome::Retry && $result->status === 500);
 * assert($result->attempt === 1 && $result->retryAt !== null);
 * assert($result->failure?->errorCode === WebhookCode::UnsuccessfulStatus);
 * ```
 *
 * References: Standard Webhooks, "Delivery success and failure"; ADR-005.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class DeliveryResult
{
    /**
     * @param int $attempt the attempt this result records, from 1
     * @param int|null $status the status the endpoint answered; null when no answer came
     * @param DateTimeImmutable|null $retryAt when to try again: set for Retry and Throttled only
     * @param WebhookException|null $failure why the attempt did not deliver; null for Delivered only
     */
    private function __construct(
        public Outcome $outcome,
        public int $attempt,
        public ?int $status,
        public ?DateTimeImmutable $retryAt,
        public ?WebhookException $failure,
    ) {}

    public static function delivered(int $attempt, int $status): self
    {
        return new self(outcome: Outcome::Delivered, attempt: $attempt, status: $status, retryAt: null, failure: null);
    }

    public static function retry(int $attempt, ?int $status, DateTimeImmutable $retryAt, WebhookException $failure): self
    {
        return new self(outcome: Outcome::Retry, attempt: $attempt, status: $status, retryAt: $retryAt, failure: $failure);
    }

    public static function throttled(int $attempt, int $status, DateTimeImmutable $retryAt, WebhookException $failure): self
    {
        return new self(outcome: Outcome::Throttled, attempt: $attempt, status: $status, retryAt: $retryAt, failure: $failure);
    }

    public static function endpointGone(int $attempt, WebhookException $failure): self
    {
        return new self(outcome: Outcome::EndpointGone, attempt: $attempt, status: 410, retryAt: null, failure: $failure);
    }

    public static function deadLettered(int $attempt, ?int $status, WebhookException $failure): self
    {
        return new self(outcome: Outcome::DeadLettered, attempt: $attempt, status: $status, retryAt: null, failure: $failure);
    }
}
