<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\WebhookConfigurationException;

/**
 * Where a webhook is sent: an https:// URL with a host, an optional port and
 * an optional path and query, read strictly so that what is checked is what
 * is connected to. The host is a DNS name, a dotted-quad IPv4 address or a
 * bracketed IPv6 address; a name whose last label reads as a number, such
 * as 127.1 or 0x7f, is refused, as are credentials, fragments, whitespace,
 * characters outside printable ASCII and broken percent-encoding.
 *
 * Preconditions: at most 2048 bytes; https only, as webhook payloads and
 * signatures must not cross the network in the clear; a port of 1 to 65535,
 * 443 by default. The scheme and the host are lowercased; the path and the
 * query are kept as written, an empty path becoming /.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; parse() resolves nothing.
 *
 * Example:
 *
 *     $url = EndpointUrl::parse('https://Hooks.Example.com:8443/in?tenant=7');
 *     $url->host;          // "hooks.example.com"
 *     $url->authority();   // "hooks.example.com:8443", the Host header
 *     $url->target;        // "/in?tenant=7"
 *
 * References: RFC 3986 §3; RFC 9110 §4.2.2 (https) and §7.2 (Host); the
 * WHATWG URL Standard (hosts that end in a number); OWASP ASVS 5.0 V1.3.6;
 * ADR-004.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3
 *
 * @api
 */
final readonly class EndpointUrl
{
    public const int MAX_BYTES = 2048;

    private const string LABEL = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

    private const string TARGET = '/\A(?:\/[A-Za-z0-9\-._~!$&\'()*+,;=:@\/%]*)?(?:\?[A-Za-z0-9\-._~!$&\'()*+,;=:@\/?%]*)?\z/';

    /** The URL as it is sent: scheme, authority and target. */
    public string $value;

    /**
     * @param string $host the host, lowercase, an IPv6 address without brackets
     * @param int $port the port, 443 when the URL gives none
     * @param string $target the path and the query: the request target
     * @param bool $literal whether the host is an IP address, which is used without resolving it
     */
    private function __construct(public string $host, public int $port, public string $target, public bool $literal)
    {
        $this->value = 'https://' . $this->authority() . $target;
    }

    /** @throws WebhookConfigurationException when the URL breaks a rule */
    public static function parse(string $url): self
    {
        if (strlen($url) > self::MAX_BYTES) {
            throw WebhookConfigurationException::invalidUrl('it is longer than ' . self::MAX_BYTES . ' bytes');
        }

        if (preg_match('/\Ahttps:\/\//i', $url) !== 1) {
            throw WebhookConfigurationException::invalidUrl('the scheme must be https');
        }

        $rest = substr($url, 8);
        $split = strcspn($rest, '/?#');
        $authority = substr($rest, 0, $split);
        $target = substr($rest, $split);

        if (str_contains($authority, '@')) {
            throw WebhookConfigurationException::invalidUrl('it must not hold credentials');
        }

        if (preg_match(self::TARGET, $target) !== 1 || preg_match('/%(?![0-9A-Fa-f]{2})/', $target) === 1) {
            throw WebhookConfigurationException::invalidUrl('the path and the query must be printable ASCII with valid percent-encoding, without a fragment');
        }

        [$host, $port, $literal] = self::authorityParts($authority);

        return new self(host: $host, port: $port, target: str_starts_with($target, '/') ? $target : '/' . $target, literal: $literal);
    }

    /** The host and, when it is not 443, the port: the value of the Host header. */
    public function authority(): string
    {
        $host = str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host;

        return $this->port === 443 ? $host : $host . ':' . $this->port;
    }

    /**
     * @return array{string, int, bool} the host, the port, whether the host is an IP address
     *
     * @throws WebhookConfigurationException
     */
    private static function authorityParts(string $authority): array
    {
        if (preg_match('/\A(?<host>\[[^\]]*\]|[^:\[\]]*)(?::(?<port>\d*))?\z/', $authority, $match) !== 1) {
            throw WebhookConfigurationException::invalidUrl('the host must be a DNS name or an IP address');
        }

        $port = isset($match['port']) ? self::port($match['port']) : 443;
        $host = strtolower($match['host']);

        if (str_starts_with($host, '[')) {
            $address = substr($host, 1, -1);

            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                throw WebhookConfigurationException::invalidUrl('the host must be a DNS name or an IP address');
            }

            return [(string) inet_ntop((string) inet_pton($address)), $port, true];
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return [$host, $port, true];
        }

        return [self::name($host), $port, false];
    }

    /** @throws WebhookConfigurationException */
    private static function port(string $port): int
    {
        $number = preg_match('/\A[1-9]\d{0,4}\z/', $port) === 1 ? (int) $port : null;

        if ($number === null || $number > 65535) {
            throw WebhookConfigurationException::invalidUrl('the port must be 1 to 65535');
        }

        return $number;
    }

    /** @throws WebhookConfigurationException */
    private static function name(string $host): string
    {
        $labels = explode('.', $host);
        $last = end($labels);

        if (strlen($host) > 253 || preg_match('/\A' . self::LABEL . '(?:\.' . self::LABEL . ')*\z/', $host) !== 1 || preg_match('/\A(?:\d+|0x[0-9a-f]*)\z/', $last) === 1) {
            throw WebhookConfigurationException::invalidUrl('the host must be a DNS name or an IP address');
        }

        return $host;
    }
}
