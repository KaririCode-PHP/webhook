<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A payload larger than the limit; a link to large content goes instead.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Validation, code 4103 (WebhookCode::PayloadTooLarge).
 * Its private constructor fixes the code; each named constructor states one
 * rule. It implements InvalidMessageException, so a catch of that name
 * takes it with the other failures of its block.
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
 * use KaririCode\Webhook\Exception\PayloadTooLargeException;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * try {
 *     WebhookMessage::create('report.ready', ['body' => str_repeat('x', 2 << 20)],
 *         new DateTimeImmutable());
 * } catch (PayloadTooLargeException $refused) {
 *     assert($refused->limit === 1_048_576);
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
final class PayloadTooLargeException extends ValidationException implements InvalidMessageException
{
    /** The most bytes a payload may take. */
    public private(set) int $limit = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::PayloadTooLarge, message: $message, previous: $previous);
    }

    public static function beyond(int $limit): self
    {
        $failure = new self("The payload exceeds {$limit} bytes; send a link to large content instead.");
        $failure->limit = $limit;

        return $failure;
    }
}
