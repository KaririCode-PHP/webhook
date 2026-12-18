<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A TCP connection to the endpoint that could not be opened.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Runtime, code 4162 (WebhookCode::ConnectFailed). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements ConnectionFailedException, so a catch of that name
 * takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule, never a URL, a secret, an id or a received value
 * (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example: an endpoint that refuses port 443 throws withError(111).
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.php.net/manual/en/function.stream-socket-client.php
 *
 * @api
 */
final class ConnectFailedException extends RuntimeException implements ConnectionFailedException
{
    /** The error number of the socket, 0 when the system gave none. */
    public private(set) int $error = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::ConnectFailed, message: $message, previous: $previous);
    }

    public static function withError(int $error): self
    {
        $failure = new self("Cannot connect to the endpoint (error {$error}).");
        $failure->error = $error;

        return $failure;
    }
}
