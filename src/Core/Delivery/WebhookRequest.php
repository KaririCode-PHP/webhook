<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\InvalidHeaderException;
use KaririCode\Webhook\Exception\InvalidMessageException;

/**
 * One attempt as a sender transmits it: the endpoint URL, the headers, the
 * three webhook headers among them, and the payload as the body. The sender
 * adds the framing headers itself (Host, Content-Length, Connection), so the
 * request may not carry them, nor Transfer-Encoding.
 *
 * Preconditions: header names are HTTP tokens; values are printable ASCII
 * and tabs, on one line, so no header can split the request.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $request = new WebhookRequest($endpoint->url, new Signer()->headers($message, $now, ...$endpoint->secrets), $message->payload);
 *     $response = new StreamSender()->send($request);
 *
 * References: RFC 9110 §5.1 (field names) and §5.5 (field values); RFC
 * 9112 §6 (message body framing); ADR-004.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5
 *
 * @api
 */
final readonly class WebhookRequest
{
    private const array FRAMING = ['host', 'content-length', 'connection', 'transfer-encoding'];

    /**
     * @param array<string, string> $headers name => value
     *
     * @throws InvalidMessageException when a header name or value could break the request
     */
    public function __construct(public EndpointUrl $url, public array $headers, public string $body)
    {
        foreach ($headers as $name => $value) {
            if (
                preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $name) !== 1
                || preg_match('/\A[\t\x20-\x7E]*\z/', $value) !== 1
                || in_array(strtolower($name), self::FRAMING, true)
            ) {
                throw InvalidHeaderException::named($name);
            }
        }
    }
}
