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
 *     EndpointGoneException::gone()->getMessage();
 *     // [WH_4182] The endpoint answered HTTP 410 Gone: disable it and stop sending.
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
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function gone(): self
    {
        return new self(WebhookCode::EndpointGone, 'The endpoint answered HTTP 410 Gone: disable it and stop sending.');
    }
}
