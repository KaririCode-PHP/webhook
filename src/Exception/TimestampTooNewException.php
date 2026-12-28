<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\UnauthenticatedException;

/**
 * A received webhook whose timestamp is further in the future than the
 * tolerance.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Unauthenticated, code 4143
 * (WebhookCode::TimestampTooNew). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * VerificationFailedException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Webhook\Exception\TimestampTooNewException;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Signer;
 * use KaririCode\Webhook\Verifier;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $secret = Secret::generate();
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $headers = new Signer()->headers($message, new DateTimeImmutable('+1 hour'), $secret);
 *
 * try {
 *     new Verifier([$secret])->verify($message->payload, $headers);
 * } catch (TimestampTooNewException $refused) {
 *     assert($refused->tolerance === 300);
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
final class TimestampTooNewException extends UnauthenticatedException implements VerificationFailedException
{
    /** The tolerance, in seconds. */
    public private(set) int $tolerance = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::TimestampTooNew, message: $message, previous: $previous);
    }

    public static function beyond(int $tolerance): self
    {
        $failure = new self("The webhook timestamp is more than {$tolerance} seconds in the future.");
        $failure->tolerance = $tolerance;

        return $failure;
    }
}
