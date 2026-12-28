<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Webhook\Exception\AddressRejectedException;
use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\DeliveryFailedException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\EndpointGoneException;
use KaririCode\Webhook\Exception\EndpointThrottledException;
use KaririCode\Webhook\Exception\HttpProtocolException;
use KaririCode\Webhook\Exception\InvalidAttemptException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use KaririCode\Webhook\Signer;
use KaririCode\Webhook\SystemClock;
use KaririCode\Webhook\WebhookMessage;
use Psr\Clock\ClockInterface;

/**
 * Makes one attempt to deliver a message to an endpoint and says what to do
 * next. Each attempt is signed afresh, with the time of the attempt and
 * every secret of the endpoint, and sent as JSON. The answer decides the
 * outcome as Standard Webhooks asks: 2xx delivers; 410 means the endpoint
 * is gone; 429, 502 and 504 ask to slow down; any other answer, a timeout
 * or a lost connection is a failure tried again after the schedule's delay,
 * or later if a Retry-After header asks, up to the longest delay; once the
 * schedule has no attempt left the message is dead-lettered, as it is at
 * once when the endpoint's address is refused.
 *
 * The dispatcher keeps no state: the application stores the message, the
 * attempt and retryAt, in a queue or a table, and calls deliver() again
 * when the time comes.
 *
 * Preconditions: the attempt is 1 to the schedule's attempts.
 *
 * Thread-safety: stateless but for the schedule's randomizer.
 *
 * Side effects: reads the clock; sends a request through the sender.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\Dispatcher;
 * use KaririCode\Webhook\Core\Delivery\Endpoint;
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\Outcome;
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * $sender = new class implements Sender {
 *     public function send(WebhookRequest $request): WebhookResponse
 *     {
 *         return new WebhookResponse(204);
 *     }
 * };
 *
 * $result = new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($result->outcome === Outcome::Delivered);
 * ```
 *
 * References: Standard Webhooks, "Delivery success and failure",
 * "Deliverability and reliability" and "Signature scheme"; RFC 9110
 * §10.2.3 (Retry-After) and §5.6.7 (HTTP-date); ADR-005.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class Dispatcher
{
    public const string USER_AGENT = 'KaririCode-Webhook';

    /** The statuses Standard Webhooks reads as a request to slow down. */
    public const array THROTTLE = [429, 502, 504];

    public function __construct(
        private Sender $sender = new StreamSender(),
        private RetrySchedule $schedule = new RetrySchedule(),
        private ClockInterface $clock = new SystemClock(),
    ) {}

    /** @throws WebhookConfigurationException when the attempt is not one the schedule has */
    public function deliver(WebhookMessage $message, Endpoint $endpoint, int $attempt = 1): DeliveryResult
    {
        if ($attempt < 1 || $attempt > $this->schedule->attempts) {
            throw InvalidAttemptException::beyond($this->schedule->attempts);
        }

        $now = $this->clock->now();
        $headers = new Signer()->headers($message, $now, ...$endpoint->secrets);
        $headers += ['content-type' => 'application/json', 'user-agent' => self::USER_AGENT];

        try {
            $response = $this->sender->send(new WebhookRequest(url: $endpoint->url, headers: $headers, body: $message->payload));
        } catch (AddressRejectedException $e) {
            return DeliveryResult::deadLettered(attempt: $attempt, status: null, failure: $e);
        } catch (ConnectionFailedException|DeliveryTimeoutException|HttpProtocolException $e) {
            $retryAt = $this->retryAt(attempt: $attempt, now: $now, wait: null);

            return $retryAt === null ? DeliveryResult::deadLettered(attempt: $attempt, status: null, failure: $e) : DeliveryResult::retry(attempt: $attempt, status: null, retryAt: $retryAt, failure: $e);
        }

        return $this->answered(attempt: $attempt, now: $now, response: $response);
    }

    private function answered(int $attempt, DateTimeImmutable $now, WebhookResponse $response): DeliveryResult
    {
        $status = $response->status;

        if ($status < 300) {
            return DeliveryResult::delivered($attempt, $status);
        }

        if ($status === 410) {
            return DeliveryResult::endpointGone($attempt, EndpointGoneException::gone());
        }

        $retryAt = $this->retryAt(attempt: $attempt, now: $now, wait: self::retryAfter($response->retryAfter, $now));

        if (in_array($status, self::THROTTLE, true)) {
            $throttled = EndpointThrottledException::status($status);

            return $retryAt === null ? DeliveryResult::deadLettered(attempt: $attempt, status: $status, failure: $throttled) : DeliveryResult::throttled(attempt: $attempt, status: $status, retryAt: $retryAt, failure: $throttled);
        }

        $failed = DeliveryFailedException::status($status);

        return $retryAt === null ? DeliveryResult::deadLettered(attempt: $attempt, status: $status, failure: $failed) : DeliveryResult::retry(attempt: $attempt, status: $status, retryAt: $retryAt, failure: $failed);
    }

    /**
     * When to try again after a failed attempt: the schedule's delay, or longer when a Retry-After header asks,
     * up to the longest delay; null when the schedule is done.
     */
    private function retryAt(int $attempt, DateTimeImmutable $now, ?int $wait): ?DateTimeImmutable
    {
        $delay = $this->schedule->delayAfter($attempt);

        if ($delay === null) {
            return null;
        }

        $seconds = $wait === null ? $delay : max($delay, min($wait, $this->schedule->longest()));

        return $now->setTimestamp($now->getTimestamp() + $seconds);
    }

    /** The seconds a Retry-After header asks to wait, delay-seconds or an IMF-fixdate (past ones negative); null when absent or unreadable. */
    private static function retryAfter(?string $value, DateTimeImmutable $now): ?int
    {
        if ($value === null) {
            return null;
        }

        if (preg_match('/\A\d{1,10}\z/', $value) === 1) {
            return (int) $value;
        }

        $date = DateTimeImmutable::createFromFormat(format: '!D, d M Y H:i:s \G\M\T', datetime: $value, timezone: new DateTimeZone('UTC'));

        return $date === false ? null : $date->getTimestamp() - $now->getTimestamp();
    }
}
