<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ResourceExhaustedException;

/**
 * The endpoint asked the sender to slow down: 429 Too Many Requests, or
 * 502 Bad Gateway or 504 Gateway Timeout, which Standard Webhooks reads as
 * an endpoint under load. The attempt failed; the next one waits at least
 * as long as a Retry-After header asks, and the sender should send less to
 * this endpoint meanwhile.
 *
 *     4181  a request to slow down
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
 *     EndpointThrottledException::status(429)->getMessage();
 *     // [WH_4181] The endpoint answered HTTP 429 and asks the sender to slow down.
 *
 * References: Standard Webhooks, "Delivery success and failure"; RFC 6585
 * §4; RFC 9110 §10.2.3 (Retry-After); kariricode/exception
 * ResourceExhaustedException; ADR-005; ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc6585#section-4
 *
 * @api
 */
final class EndpointThrottledException extends ResourceExhaustedException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message, public readonly int $status)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function status(int $status): self
    {
        return new self(code: WebhookCode::Throttled, message: "The endpoint answered HTTP {$status} and asks the sender to slow down.", status: $status);
    }
}
