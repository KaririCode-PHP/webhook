<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Delivery;

use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use KaririCode\Webhook\Secret;

/**
 * A receiver of webhooks as the sender records it: the URL to post to and
 * the secrets to sign with. Every secret signs every attempt, so while an
 * endpoint's secret is rotated it verifies with the old one or the new one.
 *
 * Preconditions: at least one secret, the current one first.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::fromString($row['secret']));
 *     $rotating = new Endpoint($endpoint->url, $newSecret, ...$endpoint->secrets);
 *
 * References: Standard Webhooks, "Signature scheme" (rotation with several
 * signatures); ADR-001; ADR-005.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class Endpoint
{
    /** @var non-empty-list<Secret> */
    public array $secrets;

    /** @throws WebhookConfigurationException when no secret is given */
    public function __construct(public EndpointUrl $url, Secret ...$secrets)
    {
        $secrets = array_values($secrets);

        if ($secrets === []) {
            throw NoSecretException::given();
        }

        $this->secrets = $secrets;
    }
}
