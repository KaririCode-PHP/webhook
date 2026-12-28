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
 * ```php
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\StreamSender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Network\AddressPolicy;
 * use KaririCode\Webhook\Exception\DeliveryTimeoutException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * $server = stream_socket_server('tcp://127.0.0.1:0');
 * $url = EndpointUrl::parse('https://' . stream_socket_get_name($server, false) . '/in');
 * // the server accepts the connection and never answers the TLS handshake
 * $sender = new StreamSender(new AddressPolicy('127.0.0.0/8'), timeoutSeconds: 0.02);
 *
 * try {
 *     $sender->send(new WebhookRequest($url, [], '{}'));
 * } catch (DeliveryTimeoutException $refused) {
 *     assert($refused->errorCode === WebhookCode::TimedOut);
 * }
 * assert(isset($refused));
 * fclose($server);
 * ```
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
    private function __construct(string $message)
    {
        parent::__construct(errorCode: WebhookCode::TimedOut, message: $message);
    }

    public static function after(float $seconds): self
    {
        return new self("The endpoint did not answer within {$seconds} seconds.");
    }
}
