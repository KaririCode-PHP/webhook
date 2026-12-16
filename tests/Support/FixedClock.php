<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Support;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final readonly class FixedClock implements ClockInterface
{
    public function __construct(private DateTimeImmutable $now = new DateTimeImmutable('2026-12-16 12:00:00 UTC')) {}

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
