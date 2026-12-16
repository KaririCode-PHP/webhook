<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\DeadlineExceededException;

/**
 * The attempt ran out of time: connecting, the TLS handshake, sending the
 * request and reading the response head share one deadline. Standard
 * Webhooks counts a timeout as a failed attempt, so the delivery is
 * retried; whether the endpoint processed the request is unknown, which the
 * webhook id lets it handle.
 *
 *     4165  the deadline of the attempt passed
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     // an endpoint that answers after 20 seconds, with the default timeout
 *     // [WH_4165] The endpoint did not answer within 15 seconds.
 *
 * References: Standard Webhooks, "Request timeouts" and "Delivery success
 * and failure"; kariricode/exception DeadlineExceededException; ADR-004;
 * ADR-007.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class DeliveryTimeoutException extends DeadlineExceededException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function after(float $seconds): self
    {
        return new self(WebhookCode::TimedOut, "The endpoint did not answer within {$seconds} seconds.");
    }
}
