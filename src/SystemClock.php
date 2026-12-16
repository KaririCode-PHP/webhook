<?php

declare(strict_types=1);

namespace KaririCode\Webhook;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/**
 * The clock the verifier and the dispatcher read when the application gives
 * none: the system time.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the system clock.
 *
 * Example:
 *
 *     new SystemClock()->now();   // the current time
 *
 * References: PSR-20 (ClockInterface); ADR-003; ADR-005.
 *
 * @see https://www.php-fig.org/psr/psr-20/
 *
 * @internal
 */
final readonly class SystemClock implements ClockInterface
{
    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
