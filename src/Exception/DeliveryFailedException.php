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
 *     DeliveryFailedException::status(500)->getMessage();
 *     // [WH_4180] The endpoint answered HTTP 500.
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
    private function __construct(WebhookCode $code, string $message, public readonly int $status)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function status(int $status): self
    {
        return new self(code: WebhookCode::UnsuccessfulStatus, message: "The endpoint answered HTTP {$status}.", status: $status);
    }
}
