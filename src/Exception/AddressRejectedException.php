<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\PermissionDeniedException;

/**
 * The endpoint's host is, or resolves to, an address the address policy
 * refuses: loopback, private, link-local, multicast, reserved or any other
 * range that is not globally reachable, unless the policy allows it. No
 * connection is opened. Retrying does not help: the endpoint must change,
 * or the policy must allow its range.
 *
 *     4160  an address the policy refuses
 *
 * Preconditions: built only through the named constructor. The message
 * never holds the host or the address, which a caller may have chosen to
 * probe the network (Specification E-047).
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
 * use KaririCode\Webhook\Exception\AddressRejectedException;
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * $request = new WebhookRequest(EndpointUrl::parse('https://169.254.169.254/latest'), [], '{}');
 *
 * try {
 *     new StreamSender()->send($request);
 * } catch (AddressRejectedException $refused) {
 *     assert($refused->errorCode === WebhookCode::AddressRejected);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: OWASP SSRF Prevention Cheat Sheet; OWASP ASVS 5.0 V1.3.6;
 * Standard Webhooks, "Server side request forgery (SSRF)";
 * kariricode/exception PermissionDeniedException; ADR-004; ADR-007.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html
 *
 * @api
 */
final class AddressRejectedException extends PermissionDeniedException implements WebhookException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: WebhookCode::AddressRejected, message: $message);
    }

    public static function notPermitted(): self
    {
        return new self('The endpoint resolves to an address that is not public (loopback, private, link-local, multicast or reserved), and the address policy does not allow it.');
    }
}
