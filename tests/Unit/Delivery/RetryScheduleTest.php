<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Delivery;

use KaririCode\Webhook\Delivery\RetrySchedule;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(RetrySchedule::class)]
final class RetryScheduleTest extends TestCase
{
    #[Test]
    public function theDefaultIsTheStandardWebhooksExample(): void
    {
        $schedule = new RetrySchedule(jitter: 0.0);

        self::assertSame(10, $schedule->attempts);
        self::assertSame([5, 300, 1800, 7200, 18000, 36000, 50400, 72000, 86400], array_map($schedule->delayAfter(...), range(1, 9)));
        self::assertNull($schedule->delayAfter(10));
        self::assertSame(86400, $schedule->longest());
        self::assertSame(272105, array_sum(RetrySchedule::STANDARD), 'about 75.5 hours, as the specification says');
    }

    #[Test]
    public function jitterMovesEachDelayByUpToTwentyPercentEachWay(): void
    {
        $schedule = new RetrySchedule(randomizer: new Randomizer(new Mt19937(1)));
        $seen = [];

        for ($i = 0; $i < 400; ++$i) {
            $delay = $schedule->delayAfter(2);
            self::assertNotNull($delay);
            self::assertGreaterThanOrEqual(240, $delay);
            self::assertLessThanOrEqual(360, $delay);
            $seen[$delay] = true;
        }

        self::assertArrayHasKey(240, $seen, 'the lowest delay is drawn');
        self::assertArrayHasKey(360, $seen, 'the highest delay is drawn');
        self::assertGreaterThan(50, count($seen));
    }

    #[Test]
    public function aSeededScheduleDrawsKnownDelays(): void
    {
        $standard = new RetrySchedule(randomizer: new Randomizer(new Mt19937(42)));
        $custom = new RetrySchedule([1000, 1000, 1000], 0.3, new Randomizer(new Mt19937(42)));

        self::assertSame([4, 258, 2151, 8152, 19836, 39600, 45966, 76519, 95402], array_map($standard->delayAfter(...), range(1, 9)));
        self::assertSame([1041, 978, 1022], array_map($custom->delayAfter(...), range(1, 3)));
    }

    #[Test]
    public function theSameSeedDrawsTheSameDelays(): void
    {
        $first = new RetrySchedule(randomizer: new Randomizer(new Mt19937(7)));
        $second = new RetrySchedule(randomizer: new Randomizer(new Mt19937(7)));

        self::assertSame(array_map($first->delayAfter(...), range(1, 9)), array_map($second->delayAfter(...), range(1, 9)));
    }

    #[Test]
    public function aDelayTooShortToMoveKeepsItsValue(): void
    {
        $schedule = new RetrySchedule([1, 4, 5], 0.2, new Randomizer(new Mt19937(3)));

        self::assertSame(1, $schedule->delayAfter(1));
        self::assertSame(4, $schedule->delayAfter(2), 'a fifth of 4 seconds rounds down to 0');
        self::assertContains($schedule->delayAfter(3), [4, 5, 6]);
    }

    #[Test]
    public function aScheduleWithoutDelaysAllowsOneAttempt(): void
    {
        $schedule = new RetrySchedule([]);

        self::assertSame(1, $schedule->attempts);
        self::assertNull($schedule->delayAfter(1));
        self::assertSame(0, $schedule->longest());
    }

    #[Test]
    public function attemptsOutsideTheScheduleHaveNoDelay(): void
    {
        $schedule = new RetrySchedule([60, 600], 0.0);

        self::assertNull($schedule->delayAfter(0));
        self::assertNull($schedule->delayAfter(-1));
        self::assertSame(60, $schedule->delayAfter(1));
        self::assertSame(600, $schedule->delayAfter(2));
        self::assertNull($schedule->delayAfter(3));
        self::assertSame(600, $schedule->longest());
    }

    #[Test]
    public function theLongestDelayIsTheLargestNotTheLast(): void
    {
        self::assertSame(600, new RetrySchedule([600, 60])->longest());
    }

    /** @return iterable<string, array{list<int>, float, string}> */
    public static function invalid(): iterable
    {
        $delay = 'each delay must be 1 to 604800 seconds';
        $jitter = 'the jitter must be 0 to 0.5';

        yield 'a delay of 0' => [[5, 0], 0.2, $delay];
        yield 'a negative delay' => [[-5], 0.2, $delay];
        yield 'a delay over 7 days' => [[604801], 0.2, $delay];
        yield 'negative jitter' => [[5], -0.01, $jitter];
        yield 'jitter over a half' => [[5], 0.51, $jitter];
        yield 'jitter that is not a number' => [[5], NAN, $jitter];
    }

    /** @param list<int> $delays */
    #[Test]
    #[DataProvider('invalid')]
    public function delaysAndJitterAreBounded(array $delays, float $jitter, string $rule): void
    {
        $this->expectExceptionObject(WebhookConfigurationException::invalidSchedule($rule));

        new RetrySchedule($delays, $jitter);
    }

    #[Test]
    public function theDelaysAreTakenInOrderWhateverTheirKeys(): void
    {
        $schedule = new RetrySchedule(['first' => 5, 'second' => 300], 0.0);

        self::assertSame([5, 300], $schedule->delays);
        self::assertSame(5, $schedule->delayAfter(1));
        self::assertSame(300, $schedule->delayAfter(2));
    }

    #[Test]
    public function theBoundsThemselvesAreAccepted(): void
    {
        $schedule = new RetrySchedule([1, 604800], 0.5);

        self::assertSame(3, $schedule->attempts);
        self::assertSame(0.5, $schedule->jitter);
        self::assertSame([1, 604800], $schedule->delays);
    }
}
