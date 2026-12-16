<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ProtocolException;

/**
 * The endpoint answered, but not with an HTTP/1.1 response head the sender
 * can read: the status line or a header line is malformed, or the head is
 * larger than the limit. The delivery counts as a failed attempt.
 *
 *     4166  a malformed status line or header line
 *     4167  a response head over the limit
 *
 * Preconditions: built only through the named constructors. Messages name
 * the part that broke the rule, never the bytes received.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     // an endpoint that answers "hello"
 *     // [WH_4166] The response is not HTTP/1.1: malformed status line.
 *
 * References: RFC 9112 §4 (status line) and §5 (field syntax); RFC 9110
 * §15; kariricode/exception ProtocolException; ADR-004; ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-4
 *
 * @api
 */
final class HttpProtocolException extends ProtocolException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function malformed(string $part): self
    {
        return new self(WebhookCode::MalformedResponse, "The response is not HTTP/1.1: malformed {$part}.");
    }

    public static function tooLarge(int $limit): self
    {
        return new self(WebhookCode::ResponseTooLarge, "The response head exceeds {$limit} bytes.");
    }
}
