<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Core\Network;

use Override;

/**
 * Resolves host names with the resolver of the system: IPv4 addresses
 * through gethostbynamel(), which reads the hosts file and DNS, then IPv6
 * addresses through the AAAA records of DNS.
 *
 * Preconditions: none. The time a lookup takes is set by the system's
 * resolver, not by the sender's timeout; an application that needs a bound
 * gives the sender a Resolver of its own.
 *
 * Thread-safety: stateless.
 *
 * Side effects: queries the system resolver and DNS.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Core\Network\SystemResolver;
 *
 * $addresses = new SystemResolver()->resolve('localhost');
 *
 * assert(in_array('127.0.0.1', $addresses, true));
 * ```
 *
 * References: PHP manual, gethostbynamel() and dns_get_record(); RFC 2606
 * (.invalid); RFC 3596 (AAAA); ADR-004.
 *
 * @see https://www.php.net/manual/en/function.dns-get-record.php
 *
 * @api
 */
final readonly class SystemResolver implements Resolver
{
    #[Override]
    public function resolve(string $host): array
    {
        set_error_handler(static fn(): bool => true);

        try {
            $ipv4 = gethostbynamel($host);
            $ipv6 = dns_get_record($host, DNS_AAAA);
        } finally {
            restore_error_handler();
        }

        $addresses = $ipv4 === false ? [] : $ipv4;

        foreach ($ipv6 === false ? [] : $ipv6 as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return $addresses;
    }
}
