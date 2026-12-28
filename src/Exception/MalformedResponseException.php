<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ProtocolException;

/**
 * A response that is not HTTP/1.1: a malformed status line, status code or
 * header line.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): family Protocol, code 4166 (WebhookCode::MalformedResponse).
 * Its private constructor fixes the code; each named constructor states one
 * rule. It implements HttpProtocolException, so a catch of that name takes
 * it with the other failures of its block.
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
 * use KaririCode\Webhook\Core\Delivery\Sender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Delivery\WebhookResponse;
 * use KaririCode\Webhook\Exception\MalformedResponseException;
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
 *         throw MalformedResponseException::statusLine();
 *     }
 * };
 *
 * $result = new Dispatcher($sender)->deliver($message, $endpoint);
 *
 * assert($result->failure instanceof MalformedResponseException);
 * assert($result->failure->errorCode === WebhookCode::MalformedResponse);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073,
 * E-074; ADR-007, ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-4
 *
 * @api
 */
final class MalformedResponseException extends ProtocolException implements HttpProtocolException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: WebhookCode::MalformedResponse, message: $message, previous: $previous);
    }

    public static function statusLine(): self
    {
        return new self('The response is not HTTP/1.1: malformed status line.');
    }

    public static function statusCode(): self
    {
        return new self('The response is not HTTP/1.1: malformed status code.');
    }

    public static function headerLine(): self
    {
        return new self('The response is not HTTP/1.1: malformed header line.');
    }
}
