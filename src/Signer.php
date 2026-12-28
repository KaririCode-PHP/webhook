<?php

declare(strict_types=1);

namespace KaririCode\Webhook;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;

/**
 * Builds the three headers of a Standard Webhooks request for one attempt:
 * webhook-id, the message's id; webhook-timestamp, the attempt's time in
 * Unix seconds; and webhook-signature, one v1 signature per secret,
 * separated by spaces, so an endpoint keeps verifying while its secret is
 * rotated. A v1 signature is v1, then the base64 HMAC-SHA256 of
 * id.timestamp.payload.
 *
 * Preconditions: at least one secret; the time is after 1970, as any
 * clock's.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Signer;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $secret = Secret::generate();
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $headers = new Signer()->headers($message, new DateTimeImmutable('@1765886400'), $secret);
 *
 * assert($headers['webhook-timestamp'] === '1765886400');
 * assert(str_starts_with($headers['webhook-signature'], 'v1,'));
 * ```
 *
 * References: Standard Webhooks, "Signature scheme" and "Webhook headers";
 * RFC 2104; ADR-001.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class Signer
{
    /**
     * @return array{webhook-id: string, webhook-timestamp: string, webhook-signature: string}
     *
     * @throws WebhookConfigurationException when no secret is given
     */
    public function headers(WebhookMessage $message, DateTimeImmutable $at, Secret ...$secrets): array
    {
        if ($secrets === []) {
            throw NoSecretException::given();
        }

        $timestamp = (string) $at->getTimestamp();
        $content = $message->id . '.' . $timestamp . '.' . $message->payload;
        $signatures = array_map(static fn(Secret $secret): string => 'v1,' . $secret->sign($content), $secrets);

        return [
            'webhook-id' => $message->id,
            'webhook-timestamp' => $timestamp,
            'webhook-signature' => implode(' ', $signatures),
        ];
    }
}
