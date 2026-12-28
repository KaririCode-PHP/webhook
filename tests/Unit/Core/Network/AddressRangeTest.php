<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Network;

use KaririCode\Webhook\Core\Network\AddressRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddressRange::class)]
final class AddressRangeTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function memberships(): iterable
    {
        yield 'first of a /8' => ['10.0.0.0/8', '10.0.0.0', true];
        yield 'last of a /8' => ['10.0.0.0/8', '10.255.255.255', true];
        yield 'past a /8' => ['10.0.0.0/8', '11.0.0.0', false];
        yield 'inside a /12, a prefix off the byte' => ['172.16.0.0/12', '172.31.255.255', true];
        yield 'past a /12' => ['172.16.0.0/12', '172.32.0.0', false];
        yield 'before a /12' => ['172.16.0.0/12', '172.15.255.255', false];
        yield 'host bits ignored' => ['192.168.1.77/24', '192.168.1.1', true];
        yield 'a single address' => ['127.0.0.1', '127.0.0.1', true];
        yield 'beside a single address' => ['127.0.0.1', '127.0.0.2', false];
        yield 'a /32' => ['203.0.113.9/32', '203.0.113.9', true];
        yield 'everything IPv4' => ['0.0.0.0/0', '198.51.100.3', true];
        yield 'everything IPv4 holds no IPv6' => ['0.0.0.0/0', '::1', false];
        yield 'IPv6 /8' => ['fd00::/8', 'fd12:3456::1', true];
        yield 'past IPv6 /8' => ['fd00::/8', 'fe00::1', false];
        yield 'IPv6 /7 off the byte' => ['fc00::/7', 'fdff::1', true];
        yield 'past IPv6 /7' => ['fc00::/7', 'fe00::1', false];
        yield 'IPv6 /10' => ['fe80::/10', 'febf:ffff::1', true];
        yield 'past IPv6 /10' => ['fe80::/10', 'fec0::1', false];
        yield 'IPv6 /96' => ['64:ff9b::/96', '64:ff9b::a00:1', true];
        yield 'past IPv6 /96' => ['64:ff9b::/96', '64:ff9b::1:a00:1', false];
        yield 'an IPv6 address alone' => ['::1', '::1', true];
        yield 'everything IPv6 holds no IPv4' => ['::/0', '10.0.0.1', false];
    }

    #[Test]
    #[DataProvider('memberships')]
    public function containsTheAddressesOfItsNetwork(string $range, string $address, bool $inside): void
    {
        self::assertSame($inside, AddressRange::parse($range)?->contains((string) inet_pton($address)));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidRanges(): iterable
    {
        yield 'empty' => [''];
        yield 'a name' => ['localhost'];
        yield 'a short IPv4 form' => ['127.1'];
        yield 'a leading zero' => ['010.0.0.0/8'];
        yield 'an IPv4 prefix over 32' => ['10.0.0.0/33'];
        yield 'an IPv6 prefix over 128' => ['fd00::/129'];
        yield 'an empty prefix' => ['10.0.0.0/'];
        yield 'a prefix with a leading zero' => ['10.0.0.0/08'];
        yield 'a negative prefix' => ['10.0.0.0/-1'];
        yield 'a zone id' => ['fe80::1%eth0'];
        yield 'two slashes' => ['10.0.0.0/8/8'];
        yield 'a malformed IPv6 address' => ['fd00:::1/8'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidRanges')]
    public function parseRefusesWhatIsNotAnAddressWithAFittingPrefix(string $range): void
    {
        self::assertNull(AddressRange::parse($range));
    }

    #[Test]
    public function aPrefixFitsTheFamily(): void
    {
        self::assertNotNull(AddressRange::parse('10.0.0.0/32'));
        self::assertNotNull(AddressRange::parse('fd00::/128'));
        self::assertNotNull(AddressRange::parse('fd00::/100'));
    }
}
