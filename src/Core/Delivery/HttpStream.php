<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\ConnectionLostException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\HttpProtocolException;
use KaririCode\Webhook\Exception\MalformedResponseException;
use KaririCode\Webhook\Exception\ResponseTooLargeException;
use KaririCode\Webhook\Exception\TlsFailedException;

/**
 * One HTTP/1.1 exchange on a connected stream, inside the attempt's
 * deadline: it completes the TLS handshake, writes the request, and reads
 * response heads until a final one, skipping 1xx interim responses. It
 * reads at most 16 KiB and never the body.
 *
 * Preconditions: the stream is a connected socket whose context holds the
 * TLS options; StreamSender closes it.
 *
 * Thread-safety: one exchange per instance.
 *
 * Side effects: network I/O on the stream.
 *
 * Example:
 *
 *     $exchange = new HttpStream($socket, Deadline::in(15.0), 15.0);
 *     $exchange->handshake();
 *     $exchange->write($request);
 *     $exchange->response();   // WebhookResponse
 *
 * References: RFC 9112 §2.2, §4 and §5; RFC 9110 §15.2 (1xx); PHP manual,
 * stream_socket_enable_crypto() and stream_select(); ADR-004.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112
 *
 * @internal
 */
final readonly class HttpStream
{
    /** The most bytes read for the response heads, interim ones included. */
    public const int MAX_HEAD = 16384;

    private const int CHUNK = 65536;

    private const int CRYPTO = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;

    private const string STATUS_LINE = '/\AHTTP\/1\.[01] (?<status>[1-5]\d\d)(?: [\t\x20-\x7E\x80-\xFF]*)?\z/';

    private const string HEADER_LINE = '/\A(?<name>[!#$%&\'*+.^_`|~0-9A-Za-z-]+):[\t ]*(?<value>[\t\x20-\x7E\x80-\xFF]*?)[\t ]*\z/';

    /**
     * @param resource $stream
     * @param float $timeout the seconds of the deadline, for the message of a timeout
     */
    public function __construct(private mixed $stream, private Deadline $deadline, private float $timeout) {}

    /**
     * Negotiates TLS without blocking, so the handshake shares the deadline.
     *
     * @throws ConnectionFailedException|DeliveryTimeoutException
     */
    public function handshake(): void
    {
        stream_set_blocking($this->stream, false);

        while (true) {
            set_error_handler(static fn(): bool => true);

            try {
                $done = stream_socket_enable_crypto($this->stream, true, self::CRYPTO);
            } finally {
                restore_error_handler();
            }

            if ($done === true) {
                break;
            }

            if ($done === false) {
                throw TlsFailedException::handshake();
            }

            $this->await();
        }

        stream_set_blocking($this->stream, true);
    }

    /** @throws ConnectionFailedException|DeliveryTimeoutException */
    public function write(string $data): void
    {
        $written = 0;
        $length = strlen($data);

        while ($written < $length) {
            $this->arm();
            set_error_handler(static fn(): bool => true);

            try {
                $bytes = fwrite($this->stream, substr($data, $written, self::CHUNK));
            } finally {
                restore_error_handler();
            }

            if ($bytes === false || $bytes === 0) {
                throw $this->failure();
            }

            $written += $bytes;
        }
    }

    /**
     * The final response: interim 1xx heads are read and skipped.
     *
     * @throws ConnectionFailedException|DeliveryTimeoutException|HttpProtocolException
     */
    public function response(): WebhookResponse
    {
        $buffer = '';
        $read = 0;

        while (true) {
            $end = strpos($buffer, "\r\n\r\n");

            if ($end === false) {
                if ($read >= self::MAX_HEAD) {
                    throw ResponseTooLargeException::beyond(self::MAX_HEAD);
                }

                $chunk = $this->read(self::MAX_HEAD - $read);
                $read += strlen($chunk);
                $buffer .= $chunk;

                continue;
            }

            $response = self::head(substr($buffer, 0, $end));

            if ($response !== null) {
                return $response;
            }

            $buffer = substr($buffer, $end + 4);
        }
    }

    public function close(): void
    {
        $stream = $this->stream;
        fclose($stream);
    }

    /**
     * A response head: the final response, or null for an interim one.
     *
     * @throws HttpProtocolException
     */
    private static function head(string $head): ?WebhookResponse
    {
        $lines = explode("\r\n", $head);

        if (preg_match(self::STATUS_LINE, $lines[0], $match) !== 1 || $match['status'] === '101') {
            throw MalformedResponseException::statusLine();
        }

        $retryAfter = null;

        foreach (array_slice($lines, 1) as $line) {
            if (preg_match(self::HEADER_LINE, $line, $field) !== 1) {
                throw MalformedResponseException::headerLine();
            }

            if ($retryAfter === null && strtolower($field['name']) === 'retry-after') {
                $retryAfter = $field['value'];
            }
        }

        $status = (int) $match['status'];

        return $status < 200 ? null : new WebhookResponse($status, $retryAfter);
    }

    /**
     * @param int<1, max> $length
     *
     * @throws ConnectionFailedException|DeliveryTimeoutException
     */
    private function read(int $length): string
    {
        $this->arm();
        set_error_handler(static fn(): bool => true);

        try {
            $chunk = fread($this->stream, $length);
        } finally {
            restore_error_handler();
        }

        if ($chunk === false || $chunk === '') {
            throw $this->failure();
        }

        return $chunk;
    }

    /**
     * Waits for the handshake to make progress.
     *
     * @throws DeliveryTimeoutException when the deadline passes first
     */
    private function await(): void
    {
        $remaining = $this->deadline->remaining();

        if ($remaining <= 0.0) {
            throw DeliveryTimeoutException::after($this->timeout);
        }

        $read = [$this->stream];
        $write = null;
        $except = null;
        set_error_handler(static fn(): bool => true);

        try {
            stream_select($read, $write, $except, (int) $remaining, (int) (fmod($remaining, 1.0) * 1_000_000.0));
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Gives the next blocking call the time that is left.
     *
     * @throws DeliveryTimeoutException when none is left
     */
    private function arm(): void
    {
        $remaining = $this->deadline->remaining();

        if ($remaining <= 0.0) {
            throw DeliveryTimeoutException::after($this->timeout);
        }

        stream_set_timeout($this->stream, (int) $remaining, (int) (fmod($remaining, 1.0) * 1_000_000.0));
    }

    private function failure(): ConnectionFailedException|DeliveryTimeoutException
    {
        return stream_get_meta_data($this->stream)['timed_out'] || $this->deadline->expired()
            ? DeliveryTimeoutException::after($this->timeout)
            : ConnectionLostException::beforeResponse();
    }
}
