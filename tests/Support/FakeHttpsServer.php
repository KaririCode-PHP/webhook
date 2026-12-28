<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Support;

/**
 * A one-connection HTTPS server for the integration tests, run in a child
 * process by HttpsServerProcess. It prints its port, serves one client and
 * writes the request it read to a JSON transcript.
 *
 * Modes: status:<code> (answers the code; 429 and 503 add Retry-After: 120,
 * 3xx a Location), interim (103 Early Hints, then 204), slow (answers after
 * two seconds), close (reads the request and hangs up), garbage (answers a
 * line that is not HTTP), huge (a head over 16 KiB), silent (plain TCP that
 * never speaks, so TLS cannot start), plain (HTTP without TLS) and old-tls
 * (TLS 1.1 and nothing newer; answers 200 if a client accepts it).
 */
final class FakeHttpsServer
{
    private const int CRYPTO = STREAM_CRYPTO_METHOD_TLSv1_2_SERVER | STREAM_CRYPTO_METHOD_TLSv1_3_SERVER;

    private const int OLD_CRYPTO = STREAM_CRYPTO_METHOD_TLSv1_1_SERVER;

    /** @param resource $client */
    private function __construct(private readonly mixed $client, private readonly string $mode) {}

    /**
     * @param list<string> $arguments the script, the mode, the transcript file, then the certificate and key files
     */
    public static function main(array $arguments): int
    {
        $mode = $arguments[1] ?? 'status:200';
        $tls = !in_array($mode, ['silent', 'plain'], true);
        $options = ['local_cert' => $arguments[3] ?? '', 'local_pk' => $arguments[4] ?? '', 'crypto_method' => self::CRYPTO];

        if ($mode === 'old-tls') {
            // OpenSSL 3 offers TLS 1.1 only at security level 0.
            $options = ['ciphers' => 'DEFAULT@SECLEVEL=0', 'crypto_method' => self::OLD_CRYPTO] + $options;
        }

        $context = stream_context_create(['ssl' => $options]);
        $server = stream_socket_server(($tls ? 'tls' : 'tcp') . '://127.0.0.1:0', $errorCode, $errorText, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

        if ($server === false) {
            fwrite(STDERR, "{$errorCode} {$errorText}\n");

            return 1;
        }

        $name = (string) stream_socket_get_name($server, false);
        fwrite(STDOUT, substr($name, (int) strrpos($name, ':') + 1) . "\n");
        fflush(STDOUT);

        set_error_handler(static fn(): bool => true);
        $client = stream_socket_accept($server, 10.0);
        restore_error_handler();

        if ($client === false) {
            return 0;
        }

        stream_set_timeout($client, 10);
        $session = new self($client, $mode);
        $request = $session->serve();
        file_put_contents($arguments[2] ?? 'php://stderr', json_encode($request, JSON_THROW_ON_ERROR));

        return 0;
    }

    /** @return array{head: list<string>, body: string} */
    private function serve(): array
    {
        if ($this->mode === 'silent') {
            sleep(3);

            return ['head' => [], 'body' => ''];
        }

        if ($this->mode === 'plain') {
            // An HTTP server answers the TLS ClientHello it cannot read, then hangs up.
            fread($this->client, 8192);
            $this->send("HTTP/1.1 400 Bad Request\r\nContent-Length: 0\r\n\r\n");
            fclose($this->client);

            return ['head' => [], 'body' => ''];
        }

        $request = $this->read();

        match ($this->mode) {
            'interim' => $this->send("HTTP/1.1 103 Early Hints\r\nLink: </style.css>; rel=preload\r\n\r\nHTTP/1.1 204 No Content\r\n\r\n"),
            'slow' => $this->later(2, "HTTP/1.1 200 OK\r\nContent-Length: 0\r\n\r\n"),
            'close' => null,
            'garbage' => $this->send("hello\r\n\r\n"),
            'huge' => $this->send("HTTP/1.1 200 OK\r\nX-Padding: " . str_repeat('a', 20000) . "\r\n\r\n"),
            'old-tls' => $this->send(self::status(200)),
            default => $this->send(self::status((int) substr($this->mode, 7))),
        };

        fclose($this->client);

        return $request;
    }

    private static function status(int $code): string
    {
        $extra = match (true) {
            $code === 429, $code === 503 => "Retry-After: 120\r\n",
            $code >= 300 && $code < 400 => "Location: https://localhost/elsewhere\r\n",
            default => '',
        };

        return "HTTP/1.1 {$code} Test\r\n{$extra}Content-Length: 2\r\n\r\nok";
    }

    /** @return array{head: list<string>, body: string} */
    private function read(): array
    {
        $buffer = '';

        while (!str_contains($buffer, "\r\n\r\n")) {
            $chunk = fread($this->client, 8192);

            if ($chunk === false || $chunk === '') {
                return ['head' => explode("\r\n", $buffer), 'body' => ''];
            }

            $buffer .= $chunk;
        }

        [$head, $body] = explode("\r\n\r\n", $buffer, 2);
        $lines = explode("\r\n", $head);
        $length = 0;

        foreach ($lines as $line) {
            if (stripos($line, 'content-length:') === 0) {
                $length = (int) trim(substr($line, 15));
            }
        }

        while (strlen($body) < $length) {
            $chunk = fread($this->client, max(1, $length - strlen($body)));

            if ($chunk === false || $chunk === '') {
                break;
            }

            $body .= $chunk;
        }

        return ['head' => $lines, 'body' => $body];
    }

    private function send(string $response): void
    {
        fwrite($this->client, $response);
    }

    private function later(int $seconds, string $response): void
    {
        sleep($seconds);
        set_error_handler(static fn(): bool => true);
        fwrite($this->client, $response);
        restore_error_handler();
    }
}
