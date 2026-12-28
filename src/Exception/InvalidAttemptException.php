<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * An attempt the retry schedule does not have.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Configuration, code 4127 (WebhookCode::InvalidAttempt).
 * Its private constructor fixes the code; each named constructor states one
 * rule. It implements WebhookConfigurationException, so a catch of that
 * name takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule, never a URL, a secret, an id or a received value
 * (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\Dispatcher;
 * use KaririCode\Webhook\Core\Delivery\Endpoint;
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\RetrySchedule;
 * use KaririCode\Webhook\Exception\InvalidAttemptException;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * $dispatcher = new Dispatcher(schedule: new RetrySchedule([60]));
 *
 * try {
 *     $dispatcher->deliver($message, $endpoint, attempt: 3);
 * } catch (InvalidAttemptException $refused) {
 *     assert($refused->attempts === 2);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final class InvalidAttemptException extends ConfigurationException implements WebhookConfigurationException
{
    /** The attempts of the retry schedule. */
    public private(set) int $attempts = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::InvalidAttempt, message: $message, previous: $previous);
    }

    public static function beyond(int $attempts): self
    {
        $failure = new self("The attempt must be 1 to {$attempts}, the attempts of the retry schedule.");
        $failure->attempts = $attempts;

        return $failure;
    }
}
