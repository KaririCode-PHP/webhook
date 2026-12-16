<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Network;

/**
 * An IPv4 or IPv6 network in CIDR notation, such as 10.0.0.0/8 or
 * fd00::/8, that answers whether an address lies inside it. A single
 * address is a network of one; bits after the prefix are ignored.
 *
 * Preconditions: addresses are in the packed form of inet_pton(): 4 bytes
 * for IPv4, 16 for IPv6; an address of the other family is never inside.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     AddressRange::parse('10.0.0.0/8')?->contains(inet_pton('10.1.2.3'));   // true
 *     AddressRange::parse('10.0.0.0/33');                                     // null
 *
 * References: RFC 4632 (CIDR); RFC 4291 §2.3 (IPv6 prefixes); ADR-004.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4632
 *
 * @internal
 */
final readonly class AddressRange
{
    private function __construct(private string $network, private int $prefix) {}

    /** The range, or null when the text is not an address with an optional prefix that fits it. */
    public static function parse(string $range): ?self
    {
        if (preg_match('/\A(?<address>[0-9A-Fa-f:.]+)(?:\/(?<prefix>0|[1-9]\d{0,2}))?\z/', $range, $match) !== 1) {
            return null;
        }

        $network = filter_var($match['address'], FILTER_VALIDATE_IP) === false ? false : inet_pton($match['address']);

        if ($network === false) {
            return null;
        }

        $bits = strlen($network) * 8;
        $prefix = isset($match['prefix']) ? (int) $match['prefix'] : $bits;

        return $prefix > $bits ? null : new self($network, $prefix);
    }

    /** Whether the packed address lies inside the range. */
    public function contains(string $address): bool
    {
        if (strlen($address) !== strlen($this->network)) {
            return false;
        }

        $whole = intdiv($this->prefix, 8);

        if (substr($address, 0, $whole) !== substr($this->network, 0, $whole)) {
            return false;
        }

        $rest = $this->prefix % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($address[$whole]) & $mask) === (ord($this->network[$whole]) & $mask);
    }
}
