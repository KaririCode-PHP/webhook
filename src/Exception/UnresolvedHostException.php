<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * An endpoint host that does not resolve to an address.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Runtime, code 4161 (WebhookCode::Unresolved). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements ConnectionFailedException, so a catch of that name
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
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\StreamSender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Network\Resolver;
 * use KaririCode\Webhook\Exception\UnresolvedHostException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * $resolver = new class implements Resolver {
 *     public function resolve(string $host): array
 *     {
 *         return [];   // the name has no address record
 *     }
 * };
 * $sender = new StreamSender(resolver: $resolver);
 * $request = new WebhookRequest(EndpointUrl::parse('https://gone.example.com/in'), [], '{}');
 *
 * try {
 *     $sender->send($request);
 * } catch (UnresolvedHostException $refused) {
 *     assert($refused->errorCode === WebhookCode::Unresolved);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc1035
 *
 * @api
 */
final class UnresolvedHostException extends RuntimeException implements ConnectionFailedException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::Unresolved, message: $message, previous: $previous);
    }

    public static function noAddress(): self
    {
        return new self('The endpoint host does not resolve to an address.');
    }
}
