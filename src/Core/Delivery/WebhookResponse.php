<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\HttpProtocolException;
use KaririCode\Webhook\Exception\MalformedResponseException;

/**
 * What the endpoint answered to an attempt, as far as the dispatcher needs
 * it: the final status, after any 1xx interim responses, and the
 * Retry-After header, which says when to try again. The body is not read:
 * Standard Webhooks decides on the status alone.
 *
 * Preconditions: the status is a final one, 200 to 599.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 *
 * $response = new WebhookResponse(503, '120');   // try again in two minutes
 *
 * assert($response->status === 503 && $response->retryAfter === '120');
 * ```
 *
 * References: RFC 9110 §15 (status codes) and §10.2.3 (Retry-After);
 * Standard Webhooks, "Delivery success and failure"; ADR-005.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-10.2.3
 *
 * @api
 */
final readonly class WebhookResponse
{
    /**
     * @param int $status the final status code
     * @param string|null $retryAfter the Retry-After header as sent, or null
     *
     * @throws HttpProtocolException when the status is not a final one
     */
    public function __construct(public int $status, public ?string $retryAfter = null)
    {
        if ($status < 200 || $status > 599) {
            throw MalformedResponseException::statusCode();
        }
    }
}
