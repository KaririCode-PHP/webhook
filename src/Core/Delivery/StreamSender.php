<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Core\Network\AddressPolicy;
use KaririCode\Webhook\Core\Network\Resolver;
use KaririCode\Webhook\Core\Network\SystemResolver;
use KaririCode\Webhook\Exception\AddressRejectedException;
use KaririCode\Webhook\Exception\ConnectFailedException;
use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\InvalidCaFileException;
use KaririCode\Webhook\Exception\InvalidTimeoutException;
use KaririCode\Webhook\Exception\UnresolvedHostException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use Override;

/**
 * Sends an attempt over PHP stream sockets, guarded against server-side
 * request forgery: the host is resolved once, every address it resolves
 * to must pass the address policy, and the connection goes to a checked
 * address while TLS verifies the certificate against the host name, so a
 * name that changes its answer cannot reach a refused address. The request
 * is a single HTTP/1.1 POST with Connection: close; redirects are never
 * followed; one deadline bounds connecting, the handshake, writing and
 * reading the response head.
 *
 * Preconditions: ext-openssl; a timeout above 0 and at most 30 seconds,
 * 15 by default (Standard Webhooks recommends 15 to 30); a CA file, when
 * given, is readable, and replaces the system's trust store, as a private
 * CA needs.
 *
 * Thread-safety: stateless; each send() opens its own connection.
 *
 * Side effects: resolves the host and opens a network connection.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\StreamSender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Exception\AddressRejectedException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * $request = new WebhookRequest(EndpointUrl::parse('https://127.0.0.1/in'), [], '{}');
 *
 * try {
 *     new StreamSender()->send($request);
 * } catch (AddressRejectedException $refused) {
 *     // loopback is not public, so no connection was opened
 *     assert($refused->errorCode === WebhookCode::AddressRejected);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: OWASP SSRF Prevention Cheat Sheet; OWASP ASVS 5.0 V1.3.6,
 * V12.1.1, V12.3.1, V12.3.2 and V12.3.4; Standard Webhooks, "Request
 * timeouts", "Delivery success and failure" and "Server side request
 * forgery (SSRF)"; RFC 9112; RFC 6066 §3 (no SNI for IP literals); ADR-004.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html
 *
 * @api
 */
final readonly class StreamSender implements Sender
{
    public const float DEFAULT_TIMEOUT = 15.0;

    public const float MAX_TIMEOUT = 30.0;

    /** @throws WebhookConfigurationException when the timeout is out of bounds or the CA file cannot be read */
    public function __construct(
        private AddressPolicy $policy = new AddressPolicy(),
        private Resolver $resolver = new SystemResolver(),
        private float $timeoutSeconds = self::DEFAULT_TIMEOUT,
        private ?string $caFile = null,
    ) {
        if (!($timeoutSeconds > 0.0 && $timeoutSeconds <= self::MAX_TIMEOUT)) {
            throw InvalidTimeoutException::outOfRange(self::MAX_TIMEOUT);
        }

        if ($caFile !== null && !(is_file($caFile) && is_readable($caFile))) {
            throw InvalidCaFileException::unreadable();
        }
    }

    #[Override]
    public function send(WebhookRequest $request): WebhookResponse
    {
        $addresses = $this->addresses($request->url);
        $deadline = Deadline::in($this->timeoutSeconds);
        $exchange = $this->connect(url: $request->url, addresses: $addresses, deadline: $deadline);

        try {
            $exchange->write(self::message($request));

            return $exchange->response();
        } finally {
            $exchange->close();
        }
    }

    /**
     * The addresses to connect to, each one checked.
     *
     * @return non-empty-list<string>
     *
     * @throws AddressRejectedException|ConnectionFailedException
     */
    private function addresses(EndpointUrl $url): array
    {
        $addresses = $url->literal ? [$url->host] : $this->resolver->resolve($url->host);

        if ($addresses === []) {
            throw UnresolvedHostException::noAddress();
        }

        foreach ($addresses as $address) {
            if (!$this->policy->permits($address)) {
                throw AddressRejectedException::notPermitted();
            }
        }

        return $addresses;
    }

    /**
     * An exchange on the first address that accepts a connection and a TLS handshake.
     *
     * @param non-empty-list<string> $addresses
     *
     * @throws ConnectionFailedException|DeliveryTimeoutException
     */
    private function connect(EndpointUrl $url, array $addresses, Deadline $deadline): HttpStream
    {
        $address = array_shift($addresses);

        try {
            return $this->open(url: $url, address: $address, deadline: $deadline);
        } catch (ConnectionFailedException $e) {
            return $addresses === [] ? throw $e : $this->connect(url: $url, addresses: $addresses, deadline: $deadline);
        }
    }

    /** @throws ConnectionFailedException|DeliveryTimeoutException */
    private function open(EndpointUrl $url, string $address, Deadline $deadline): HttpStream
    {
        $socket = 'tcp://' . (str_contains($address, ':') ? '[' . $address . ']' : $address) . ':' . $url->port;
        $context = stream_context_create(['ssl' => $this->tls($url)]);
        set_error_handler(static fn(): bool => true);

        try {
            $stream = stream_socket_client($socket, $error, $text, $deadline->remaining(), STREAM_CLIENT_CONNECT, $context);
        } finally {
            restore_error_handler();
        }

        if ($stream === false) {
            throw $deadline->expired() ? DeliveryTimeoutException::after($this->timeoutSeconds) : ConnectFailedException::withError($error > 0 ? $error : 0);
        }

        $exchange = new HttpStream(stream: $stream, deadline: $deadline, timeout: $this->timeoutSeconds);

        try {
            $exchange->handshake();
        } catch (ConnectionFailedException|DeliveryTimeoutException $e) {
            $exchange->close();

            throw $e;
        }

        return $exchange;
    }

    /** @return array<string, bool|int|string> */
    private function tls(EndpointUrl $url): array
    {
        $options = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $url->host,
            'SNI_enabled' => !$url->literal,
            'disable_compression' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ];

        if ($this->caFile !== null) {
            $options['cafile'] = $this->caFile;
        }

        return $options;
    }

    private static function message(WebhookRequest $request): string
    {
        $head = 'POST ' . $request->url->target . " HTTP/1.1\r\nHost: " . $request->url->authority() . "\r\n";

        foreach ($request->headers as $name => $value) {
            $head .= $name . ': ' . $value . "\r\n";
        }

        return $head . 'Content-Length: ' . strlen($request->body) . "\r\nConnection: close\r\n\r\n" . $request->body;
    }
}
