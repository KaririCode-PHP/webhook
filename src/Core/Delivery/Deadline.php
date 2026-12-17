<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

/**
 * The moment an attempt must be over by, on the monotonic clock, so that
 * connecting, the TLS handshake, writing and reading share one budget and a
 * change of the wall clock cannot stretch it.
 *
 * Preconditions: the seconds are above 0.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads the monotonic clock.
 *
 * Example:
 *
 *     $deadline = Deadline::in(15.0);
 *     $deadline->remaining();   // 15.0, falling to 0.0
 *
 * References: PHP manual, hrtime(); Standard Webhooks, "Request timeouts";
 * ADR-004.
 *
 * @see https://www.php.net/manual/en/function.hrtime.php
 *
 * @internal
 */
final readonly class Deadline
{
    private function __construct(private float $at) {}

    public static function in(float $seconds): self
    {
        return new self((float) hrtime(true) + $seconds * 1e9);
    }

    /** The seconds left, never below 0. */
    public function remaining(): float
    {
        return max(0.0, ($this->at - (float) hrtime(true)) / 1e9);
    }

    public function expired(): bool
    {
        return $this->remaining() <= 0.0;
    }
}
