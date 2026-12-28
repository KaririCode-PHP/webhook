<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

/**
 * What became of an attempt, and so what the application does next with
 * the message:
 *
 *     Delivered     the endpoint answered 2xx: done
 *     Retry         the attempt failed: try again at retryAt
 *     Throttled     the endpoint asked to slow down (429, 502, 504): try
 *                   again at retryAt and send less to it meanwhile
 *     EndpointGone  the endpoint answered 410: disable it, stop sending
 *     DeadLettered  no attempt is left, or the endpoint's address is
 *                   refused: keep the message for a manual replay
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum case is immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\Outcome;
 *
 * $outcome = Outcome::from('throttled');
 *
 * assert(!$outcome->isFinal());   // schedule another attempt
 * assert(Outcome::EndpointGone->isFinal());
 * ```
 *
 * References: Standard Webhooks, "Delivery success and failure" and
 * "Deliverability and reliability"; ADR-005.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
enum Outcome: string
{
    case Delivered = 'delivered';
    case Retry = 'retry';
    case Throttled = 'throttled';
    case EndpointGone = 'endpoint_gone';
    case DeadLettered = 'dead_lettered';

    /** Whether the message is settled: no further attempt follows. */
    public function isFinal(): bool
    {
        return $this !== self::Retry && $this !== self::Throttled;
    }
}
