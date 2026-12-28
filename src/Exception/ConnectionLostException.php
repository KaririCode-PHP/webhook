<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A connection the endpoint closed before the response head.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Runtime, code 4164 (WebhookCode::ConnectionLost). Its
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
 * use KaririCode\Webhook\Core\Delivery\Dispatcher;
 * use KaririCode\Webhook\Core\Delivery\Endpoint;
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\Outcome;
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Exception\ConnectionLostException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\WebhookMessage;
 *
 * $data = ['invoice' => 'inv_1042'];
 * $message = WebhookMessage::create('invoice.paid', $data, new DateTimeImmutable());
 * $endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());
 * // stands for an HTTPS endpoint that misbehaves
 * $sender = new class implements Sender {
 *     public function send(WebhookRequest $request): WebhookResponse
 *     {
 *         throw ConnectionLostException::beforeResponse();
 *     }
 * };
 *
 * $result = new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($result->outcome === Outcome::Retry);
 * assert($result->failure instanceof ConnectionLostException);
 * assert($result->failure->errorCode === WebhookCode::ConnectionLost);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-9.6
 *
 * @api
 */
final class ConnectionLostException extends RuntimeException implements ConnectionFailedException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::ConnectionLost, message: $message, previous: $previous);
    }

    public static function beforeResponse(): self
    {
        return new self('The endpoint closed the connection before the response head.');
    }
}
