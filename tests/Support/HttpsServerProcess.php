<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Support;

use RuntimeException;

/** FakeHttpsServer in a child process: its port, then the request it read. */
final class HttpsServerProcess
{
    /** @var resource|null */
    private mixed $process;

    /** @param resource $process */
    private function __construct(mixed $process, public readonly int $port, private readonly string $transcript)
    {
        $this->process = $process;
    }

    public static function start(string $mode, TestCertificate $certificate): self
    {
        $transcript = (string) tempnam(sys_get_temp_dir(), 'https-transcript-');
        $command = [PHP_BINARY, __DIR__ . '/https-server.php', $mode, $transcript, $certificate->certificateFile, $certificate->keyFile];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);

        if ($process === false) {
            throw new RuntimeException('Cannot start the test HTTPS server.');
        }

        $port = (int) fgets($pipes[1]);
        fclose($pipes[1]);

        if ($port === 0) {
            throw new RuntimeException('The test HTTPS server did not report its port.');
        }

        return new self($process, $port, $transcript);
    }

    /**
     * Waits for the server to finish and returns the request it read.
     *
     * @return array{head: list<string>, body: string}
     */
    public function transcript(): array
    {
        $this->wait();
        $decoded = json_decode((string) file_get_contents($this->transcript), true, 8, JSON_THROW_ON_ERROR);

        if (!is_array($decoded) || !is_array($decoded['head'] ?? null) || !is_string($decoded['body'] ?? null)) {
            throw new RuntimeException('The test HTTPS server wrote no transcript.');
        }

        return [
            'head' => array_values(array_map(static fn(mixed $line): string => is_string($line) ? $line : '', $decoded['head'])),
            'body' => $decoded['body'],
        ];
    }

    /** Ends the server if it still runs and removes its transcript. */
    public function stop(): void
    {
        if ($this->process !== null) {
            proc_terminate($this->process);
            $this->wait();
        }

        if (is_file($this->transcript)) {
            unlink($this->transcript);
        }
    }

    private function wait(): void
    {
        if ($this->process !== null) {
            proc_close($this->process);
            $this->process = null;
        }
    }
}
