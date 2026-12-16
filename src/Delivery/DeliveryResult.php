<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Delivery;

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
 *     $result = $dispatcher->deliver($message, $endpoint, attempt: 3);
 *     $result->outcome;                  // Outcome::Retry
 *     $result->retryAt;                  // now + about 30 minutes
 *     $result->failure?->getMessage();   // "[WH_4180] The endpoint answered HTTP 500."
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
        return new self(Outcome::Delivered, $attempt, $status, null, null);
    }

    public static function retry(int $attempt, ?int $status, DateTimeImmutable $retryAt, WebhookException $failure): self
    {
        return new self(Outcome::Retry, $attempt, $status, $retryAt, $failure);
    }

    public static function throttled(int $attempt, int $status, DateTimeImmutable $retryAt, WebhookException $failure): self
    {
        return new self(Outcome::Throttled, $attempt, $status, $retryAt, $failure);
    }

    public static function endpointGone(int $attempt, WebhookException $failure): self
    {
        return new self(Outcome::EndpointGone, $attempt, 410, null, $failure);
    }

    public static function deadLettered(int $attempt, ?int $status, WebhookException $failure): self
    {
        return new self(Outcome::DeadLettered, $attempt, $status, null, $failure);
    }
}
