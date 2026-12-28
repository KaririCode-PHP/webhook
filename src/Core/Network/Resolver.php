<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Network;

/**
 * Turns an endpoint's host name into the addresses the sender checks and
 * connects to. The sender resolves once per attempt and connects to an
 * address it checked, so a name that changes its answer between the check
 * and the connection (DNS rebinding) cannot reach a refused address.
 *
 * Preconditions: the host is a DNS name, never an IP literal: the sender
 * uses a literal as it is.
 *
 * Thread-safety: an implementation states its own.
 *
 * Side effects: an implementation may query DNS.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Delivery\EndpointUrl;
 * use KaririCode\Webhook\Core\Delivery\StreamSender;
 * use KaririCode\Webhook\Core\Delivery\WebhookRequest;
 * use KaririCode\Webhook\Core\Network\Resolver;
 * use KaririCode\Webhook\Exception\AddressRejectedException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * $resolver = new class implements Resolver {
 *     public function resolve(string $host): array
 *     {
 *         return ['10.0.0.8'];   // whatever the name says, it points inside the network
 *     }
 * };
 * $sender = new StreamSender(resolver: $resolver);
 * $request = new WebhookRequest(EndpointUrl::parse('https://hooks.example.com/in'), [], '{}');
 *
 * try {
 *     $sender->send($request);
 * } catch (AddressRejectedException $refused) {
 *     assert($refused->errorCode === WebhookCode::AddressRejected);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: OWASP SSRF Prevention Cheat Sheet ("connects to the validated
 * IP while preserving the original hostname"); ADR-004.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html
 *
 * @api
 */
interface Resolver
{
    /**
     * The IPv4 and IPv6 addresses of the host, in text form; an empty list when it has none.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
