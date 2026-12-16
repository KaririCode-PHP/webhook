<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Delivery;

use KaririCode\Webhook\Exception\WebhookConfigurationException;
use Random\Randomizer;

/**
 * When a failed delivery is tried again: a list of delays, the first after
 * the first attempt, so a schedule of n delays allows n + 1 attempts. The
 * default is the example schedule of Standard Webhooks: immediately, then
 * 5 seconds, 5 minutes, 30 minutes, 2, 5, 10, 14, 20 and 24 hours after
 * each failure, about three days in all. Each delay moves by a random share
 * of up to ±20% (the jitter), so deliveries that failed together do not
 * return together.
 *
 * Preconditions: each delay is 1 second to 7 days; the jitter is 0 to 0.5.
 *
 * Thread-safety: immutable but for the randomizer's engine, which advances
 * with each delay drawn.
 *
 * Side effects: delayAfter() draws a random number when the jitter is above 0.
 *
 * Example:
 *
 *     $schedule = new RetrySchedule();
 *     $schedule->attempts;          // 10
 *     $schedule->delayAfter(1);     // 4 to 6 (5 seconds ± 20%)
 *     $schedule->delayAfter(10);    // null: the last attempt
 *     new RetrySchedule([60, 600], jitter: 0.0)->delayAfter(2);   // 600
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

    public const float DEFAULT_JITTER = 0.2;

    public const float MAX_JITTER = 0.5;

    public const int MAX_DELAY = 604800;

    /**
     * The seconds to wait after each failed attempt but the last, in order.
     *
     * @var list<int>
     */
    public array $delays;

    /** How many attempts the schedule allows: one more than its delays. */
    public int $attempts;

    /** The jitter in thousandths, so a delay moves by whole seconds. */
    private int $permille;

    /**
     * @param array<int> $delays the seconds to wait after each failed attempt but the last, in order
     * @param float $jitter the share of a delay it may move by, each way
     *
     * @throws WebhookConfigurationException when a delay or the jitter is out of bounds
     */
    public function __construct(
        array $delays = self::STANDARD,
        public float $jitter = self::DEFAULT_JITTER,
        private Randomizer $randomizer = new Randomizer(),
    ) {
        $this->delays = array_values($delays);

        foreach ($this->delays as $delay) {
            if ($delay < 1 || $delay > self::MAX_DELAY) {
                throw WebhookConfigurationException::invalidSchedule('each delay must be 1 to ' . self::MAX_DELAY . ' seconds');
            }
        }

        if (!($jitter >= 0.0 && $jitter <= self::MAX_JITTER)) {
            throw WebhookConfigurationException::invalidSchedule('the jitter must be 0 to 0.5');
        }

        $this->attempts = count($this->delays) + 1;
        $this->permille = (int) round($jitter * 1000.0);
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
        $spread = intdiv($delay * $this->permille, 1000);

        return $delay + $this->randomizer->getInt(-$spread, $spread);
    }
}
