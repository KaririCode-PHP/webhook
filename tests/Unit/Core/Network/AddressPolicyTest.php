<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Network;

use KaririCode\Webhook\Core\Network\AddressPolicy;
use KaririCode\Webhook\Core\Network\AddressRange;
use KaririCode\Webhook\Exception\InvalidRangeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddressPolicy::class)]
#[CoversClass(AddressRange::class)]
final class AddressPolicyTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function notPublic(): iterable
    {
        yield 'this network' => ['0.0.0.0'];
        yield 'private 10/8' => ['10.1.2.3'];
        yield 'shared, carrier-grade NAT' => ['100.64.0.1'];
        yield 'loopback' => ['127.0.0.1'];
        yield 'loopback, another address' => ['127.255.0.9'];
        yield 'link-local, a cloud metadata service' => ['169.254.169.254'];
        yield 'private 172.16/12' => ['172.16.0.1'];
        yield 'IETF protocol assignments' => ['192.0.0.8'];
        yield 'documentation, TEST-NET-1' => ['192.0.2.1'];
        yield 'the retired 6to4 relay' => ['192.88.99.1'];
        yield 'private 192.168/16' => ['192.168.1.1'];
        yield 'benchmarking' => ['198.18.0.1'];
        yield 'documentation, TEST-NET-2' => ['198.51.100.1'];
        yield 'documentation, TEST-NET-3' => ['203.0.113.1'];
        yield 'multicast' => ['224.0.0.1'];
        yield 'multicast, SSDP' => ['239.255.255.250'];
        yield 'reserved' => ['240.0.0.1'];
        yield 'broadcast' => ['255.255.255.255'];
        yield 'IPv6 unspecified' => ['::'];
        yield 'IPv6 loopback' => ['::1'];
        yield 'IPv4-mapped loopback' => ['::ffff:127.0.0.1'];
        yield 'IPv4-mapped metadata service' => ['::ffff:169.254.169.254'];
        yield 'IPv4-compatible' => ['::127.0.0.1'];
        yield 'IPv4-translated loopback' => ['::ffff:0:127.0.0.1'];
        yield 'IPv4-translated metadata service' => ['::ffff:0:169.254.169.254'];
        yield 'NAT64 of a private address' => ['64:ff9b::a00:1'];
        yield 'NAT64 of loopback' => ['64:ff9b::7f00:1'];
        yield 'local-use NAT64' => ['64:ff9b:1::1'];
        yield 'discard-only' => ['100::1'];
        yield 'Teredo' => ['2001::1'];
        yield 'IPv6 benchmarking' => ['2001:2::1'];
        yield 'IPv6 documentation' => ['2001:db8::1'];
        yield '6to4' => ['2002:a00:1::1'];
        yield 'IPv6 documentation, 3fff::/20' => ['3fff::1'];
        yield 'IPv6 not allocated, below 2000::/3' => ['1fff:ffff::1'];
        yield 'IPv6 not allocated, above 2000::/3' => ['4000::1'];
        yield 'IPv6 not allocated, 8000::/3' => ['8000::1'];
        yield 'SRv6' => ['5f00::1'];
        yield 'unique local' => ['fd12::1'];
        yield 'link-local' => ['fe80::1'];
        yield 'site-local' => ['fec0::1'];
        yield 'IPv6 multicast, link scope' => ['ff02::1'];
        yield 'IPv6 multicast, global scope' => ['ff0e::1'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notPublic')]
    public function refusesAddressesThatAreNotPublic(string $address): void
    {
        self::assertFalse(new AddressPolicy()->permits($address));
    }

    /** @return iterable<string, array{string}> */
    public static function public(): iterable
    {
        yield 'a public IPv4 address' => ['8.8.8.8'];
        yield 'another one' => ['1.1.1.1'];
        yield 'next to TEST-NET-3' => ['203.0.114.7'];
        yield 'a public IPv6 address' => ['2606:4700:4700::1111'];
        yield 'another IPv6 one' => ['2001:4860:4860::8888'];
        yield 'a third IPv6 one' => ['2400::1'];
        yield 'near the end of global unicast' => ['3ffe:ffff::1'];
        yield 'NAT64 of a public address' => ['64:ff9b::808:808'];
        yield 'AS112 delegation' => ['2620:4f:8000::1'];
    }

    #[Test]
    #[DataProvider('public')]
    public function permitsPublicAddresses(string $address): void
    {
        self::assertTrue(new AddressPolicy()->permits($address));
    }

    /** @return iterable<string, array{string}> */
    public static function notAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'a name' => ['example.com'];
        yield 'a short IPv4 form' => ['8.8.8'];
        yield 'brackets' => ['[2606:4700:4700::1111]'];
        yield 'a CIDR range' => ['8.8.8.0/24'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notAddresses')]
    public function refusesWhatIsNotAnAddress(string $value): void
    {
        self::assertFalse(new AddressPolicy('0.0.0.0/0', '::/0')->permits($value));
    }

    #[Test]
    public function allowedRangesOpenPrivateNetworks(): void
    {
        $policy = new AddressPolicy('10.20.0.0/16', 'fd00::/8', '127.0.0.1');

        self::assertTrue($policy->permits('10.20.1.5'));
        self::assertFalse($policy->permits('10.21.1.5'));
        self::assertTrue($policy->permits('fd00::5'));
        self::assertTrue($policy->permits('127.0.0.1'));
        self::assertFalse($policy->permits('127.0.0.2'));
        self::assertTrue($policy->permits('8.8.8.8'), 'public addresses stay permitted');
    }

    #[Test]
    public function anAllowedRangeOpensEvenWhatIsNeverPublic(): void
    {
        self::assertTrue(new AddressPolicy('224.0.0.0/4')->permits('239.255.255.250'));
        self::assertTrue(new AddressPolicy('64:ff9b::/96')->permits('64:ff9b::a00:1'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRangeThatIsNotOneIsRefused(): void
    {
        $this->expectExceptionObject(InvalidRangeException::malformed());

        new AddressPolicy('10.0.0.0/8', 'intranet');
    }
}
