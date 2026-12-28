<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Network;

use KaririCode\Webhook\Exception\InvalidRangeException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;

/**
 * Decides which addresses a webhook may be sent to, so an endpoint URL
 * cannot reach the sender's own network (server-side request forgery). An
 * address is permitted when it lies in a range the policy allows, or when
 * it is globally reachable: PHP's FILTER_FLAG_GLOBAL_RANGE (RFC 6890),
 * minus the ranges that flag lets through but that are not public:
 * multicast (224.0.0.0/4), the retired 6to4 relay (192.88.99.0/24),
 * documentation (3fff::/20) and all IPv6 outside 2000::/3, the block that
 * global unicast addresses come from. That leaves out multicast, site-local,
 * local-use NAT64, SRv6, IPv4-translated (::ffff:0:0:0/96) and unallocated
 * addresses. An address in the NAT64 prefix 64:ff9b::/96 is judged by the
 * IPv4 address it carries.
 *
 * Preconditions: an allowed range is an address or a CIDR range, such as
 * 10.0.0.0/8 for webhooks on a private network or 127.0.0.1 in tests.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Network\AddressPolicy;
 *
 * $public = new AddressPolicy();
 *
 * assert($public->permits('203.0.114.7'));
 * assert(!$public->permits('169.254.169.254'));   // link-local: a cloud metadata service
 * assert(new AddressPolicy('10.20.0.0/16')->permits('10.20.1.5'));
 * ```
 *
 * References: OWASP SSRF Prevention Cheat Sheet; OWASP ASVS 5.0 V1.3.6;
 * RFC 6890 and the IANA special-purpose address registries; RFC 3587
 * (2000::/3); RFC 6052 (64:ff9b::/96); RFC 2765 (IPv4-translated); RFC 7526;
 * RFC 9637; ADR-004.
 *
 * @see https://www.iana.org/assignments/iana-ipv6-special-registry/
 *
 * @api
 */
final readonly class AddressPolicy
{
    /** Ranges PHP's global-range filter accepts that are not public (ADR-004). */
    private const array NOT_PUBLIC = ['224.0.0.0/4', '192.88.99.0/24', '::/3', '4000::/2', '8000::/1', '3fff::/20'];

    /** @var array<AddressRange> */
    private array $allowed;

    /** @var list<AddressRange> */
    private array $notPublic;

    private AddressRange $nat64;

    /**
     * @param string ...$allowedRanges ranges permitted besides public addresses, such as 10.0.0.0/8
     *
     * @throws WebhookConfigurationException when a range is not an address with an optional prefix
     */
    public function __construct(string ...$allowedRanges)
    {
        $this->allowed = array_map(self::range(...), $allowedRanges);
        $this->notPublic = array_map(self::range(...), self::NOT_PUBLIC);
        $this->nat64 = self::range('64:ff9b::/96');
    }

    /** Whether a webhook may be sent to the address, an IPv4 or IPv6 address in text form. */
    public function permits(string $address): bool
    {
        $packed = filter_var($address, FILTER_VALIDATE_IP) === false ? false : inet_pton($address);

        if ($packed === false) {
            return false;
        }

        foreach ($this->allowed as $range) {
            if ($range->contains($packed)) {
                return true;
            }
        }

        return $this->isPublic($packed);
    }

    private function isPublic(string $packed): bool
    {
        if ($this->nat64->contains($packed)) {
            return $this->isPublic(substr($packed, 12));
        }

        foreach ($this->notPublic as $range) {
            if ($range->contains($packed)) {
                return false;
            }
        }

        return filter_var((string) inet_ntop($packed), FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /** @throws WebhookConfigurationException */
    private static function range(string $range): AddressRange
    {
        return AddressRange::parse($range) ?? throw InvalidRangeException::malformed();
    }
}
