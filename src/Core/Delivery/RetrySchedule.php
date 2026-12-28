<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\InvalidScheduleException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use Random\Randomizer;

/**
 * When a failed delivery is tried again: a list of delays, the first after
 * the first attempt, so a schedule of n delays allows n + 1 attempts. The
 * default is the example schedule of Standard Webhooks: immediately, then
 * 5 seconds, 5 minutes, 30 minutes, 2, 5, 10, 14, 20 and 24 hours, each
 * counted from the start of the attempt before it, about three days in all
 * (the caller adds the delay). Each delay moves by up to 20% of
 * itself either way, in whole seconds (the jitter), so deliveries that
 * failed together do not return together.
 *
 * Preconditions: each delay is 1 second to 7 days; the jitter is 0 to 50
 * percent.
 *
 * Thread-safety: immutable but for the randomizer's engine, which advances
 * with each delay drawn.
 *
 * Side effects: delayAfter() draws a random number from the randomizer.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\RetrySchedule;
 *
 * $schedule = new RetrySchedule([60, 600], jitterPercent: 0);
 *
 * assert($schedule->attempts === 3 && $schedule->longest() === 600);
 * assert($schedule->delayAfter(2) === 600);
 * assert($schedule->delayAfter(3) === null);   // that was the last attempt
 * ```
 *
 * References: Standard Webhooks, "Deliverability and reliability"
 * (exponential backoff with jitter over several days, and its example
 * schedule); ADR-005.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class RetrySchedule
{
    /** The delays of the Standard Webhooks example, in seconds. */
    public const array STANDARD = [5, 300, 1800, 7200, 18000, 36000, 50400, 72000, 86400];

    public const int DEFAULT_JITTER_PERCENT = 20;

    public const int MAX_JITTER_PERCENT = 50;

    public const int MAX_DELAY = 604800;

    /**
     * The seconds to wait after each failed attempt but the last, in order.
     *
     * @var list<int>
     */
    public array $delays;

    /** How many attempts the schedule allows: one more than its delays. */
    public int $attempts;

    /**
     * @param array<int> $delays the seconds to wait after each failed attempt but the last, in order
     * @param int $jitterPercent how far a delay may move, each way, in percent of itself
     *
     * @throws WebhookConfigurationException when a delay or the jitter is out of bounds
     */
    public function __construct(
        array $delays = self::STANDARD,
        public int $jitterPercent = self::DEFAULT_JITTER_PERCENT,
        private Randomizer $randomizer = new Randomizer(),
    ) {
        $this->delays = array_values($delays);

        foreach ($this->delays as $delay) {
            if ($delay < 1 || $delay > self::MAX_DELAY) {
                throw InvalidScheduleException::delayOutOfRange(self::MAX_DELAY);
            }
        }

        if ($jitterPercent < 0 || $jitterPercent > self::MAX_JITTER_PERCENT) {
            throw InvalidScheduleException::jitterOutOfRange(self::MAX_JITTER_PERCENT);
        }

        $this->attempts = count($this->delays) + 1;
    }

    /** The seconds to wait after the failed attempt, jitter included; null when it was the last one. */
    public function delayAfter(int $attempt): ?int
    {
        $delay = $attempt >= 1 ? ($this->delays[$attempt - 1] ?? null) : null;

        return $delay === null ? null : $this->jittered($delay);
    }

    /** The longest delay without jitter, which bounds how long a Retry-After header can hold a message back. */
    public function longest(): int
    {
        return $this->delays === [] ? 0 : max($this->delays);
    }

    private function jittered(int $delay): int
    {
        $spread = intdiv($delay * $this->jitterPercent, 100);

        return $delay + $this->randomizer->getInt(-$spread, $spread);
    }
}
