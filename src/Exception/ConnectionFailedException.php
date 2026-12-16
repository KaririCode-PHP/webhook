<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The request did not reach the endpoint, or its answer did not come back:
 * the host does not resolve, the connection is refused, the TLS handshake
 * fails, or the endpoint closes the connection before the response head.
 * Another attempt may succeed.
 *
 *     4161–4164  the name, the connection, TLS, a lost connection
 *
 * Preconditions: built only through the named constructors. Messages never
 * hold the host, the address or the URL (Specification E-047); the
 * operating system's error number is kept.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new StreamSender(new AddressPolicy('127.0.0.0/8'))->send($requestToAClosedPort);
 *     // [WH_4162] Cannot connect to the endpoint (error 111).
 *
 * References: RFC 9110 §4.3.4 (https); RFC 9112; kariricode/exception
 * RuntimeException; ADR-004; ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-4.3.4
 *
 * @api
 */
final class ConnectionFailedException extends RuntimeException implements WebhookException
{
    private function __construct(WebhookCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function unresolved(): self
    {
        return new self(WebhookCode::Unresolved, 'The endpoint host does not resolve to an address.');
    }

    public static function connectFailed(int $error): self
    {
        return new self(WebhookCode::ConnectFailed, "Cannot connect to the endpoint (error {$error}).");
    }

    public static function tlsFailed(): self
    {
        return new self(WebhookCode::TlsFailed, 'The TLS handshake with the endpoint failed: the certificate must be valid for the host and signed by a trusted authority or the CA file.');
    }

    public static function connectionLost(): self
    {
        return new self(WebhookCode::ConnectionLost, 'The endpoint closed the connection before the response head.');
    }
}
