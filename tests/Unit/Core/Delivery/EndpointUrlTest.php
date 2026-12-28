<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Delivery;

use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Exception\InvalidUrlException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EndpointUrl::class)]
final class EndpointUrlTest extends TestCase
{
    /** @return iterable<string, array{string, string, int, string, bool, string, string}> */
    public static function valid(): iterable
    {
        yield 'a host alone' => ['https://hooks.example.com', 'hooks.example.com', 443, '/', false, 'hooks.example.com', 'https://hooks.example.com/'];
        yield 'a path' => ['https://hooks.example.com/in', 'hooks.example.com', 443, '/in', false, 'hooks.example.com', 'https://hooks.example.com/in'];
        yield 'case folded in the scheme and the host only' => ['HTTPS://Hooks.Example.COM/In?Tenant=7', 'hooks.example.com', 443, '/In?Tenant=7', false, 'hooks.example.com', 'https://hooks.example.com/In?Tenant=7'];
        yield 'a port' => ['https://hooks.example.com:8443/in', 'hooks.example.com', 8443, '/in', false, 'hooks.example.com:8443', 'https://hooks.example.com:8443/in'];
        yield 'port 443 written out' => ['https://hooks.example.com:443/in', 'hooks.example.com', 443, '/in', false, 'hooks.example.com', 'https://hooks.example.com/in'];
        yield 'the highest port' => ['https://h.example:65535', 'h.example', 65535, '/', false, 'h.example:65535', 'https://h.example:65535/'];
        yield 'port 1' => ['https://h.example:1/', 'h.example', 1, '/', false, 'h.example:1', 'https://h.example:1/'];
        yield 'a query without a path' => ['https://hooks.example.com?token=abc', 'hooks.example.com', 443, '/?token=abc', false, 'hooks.example.com', 'https://hooks.example.com/?token=abc'];
        yield 'reserved and percent-encoded characters' => ["https://h.example/a-b_c.d~e/!$&'()*+,;=:@%2F?q=a/b?c%20d", 'h.example', 443, "/a-b_c.d~e/!$&'()*+,;=:@%2F?q=a/b?c%20d", false, 'h.example', "https://h.example/a-b_c.d~e/!$&'()*+,;=:@%2F?q=a/b?c%20d"];
        yield 'an IPv4 address' => ['https://203.0.114.7/in', '203.0.114.7', 443, '/in', true, '203.0.114.7', 'https://203.0.114.7/in'];
        yield 'an IPv6 address, made canonical' => ['https://[2001:DB8:0:0::1]:8443/in', '2001:db8::1', 8443, '/in', true, '[2001:db8::1]:8443', 'https://[2001:db8::1]:8443/in'];
        yield 'a single label' => ['https://localhost:9000/', 'localhost', 9000, '/', false, 'localhost:9000', 'https://localhost:9000/'];
        yield 'a punycode label' => ['https://xn--bcher-kva.example/in', 'xn--bcher-kva.example', 443, '/in', false, 'xn--bcher-kva.example', 'https://xn--bcher-kva.example/in'];
        yield 'digits in the last label beside letters' => ['https://h.example1', 'h.example1', 443, '/', false, 'h.example1', 'https://h.example1/'];
        yield 'a label of 63 characters' => ['https://' . str_repeat('a', 63) . '.example', str_repeat('a', 63) . '.example', 443, '/', false, str_repeat('a', 63) . '.example', 'https://' . str_repeat('a', 63) . '.example/'];
    }

    #[Test]
    #[DataProvider('valid')]
    public function readsAnHttpsUrl(string $url, string $host, int $port, string $target, bool $literal, string $authority, string $value): void
    {
        $parsed = EndpointUrl::parse($url);

        self::assertSame([$host, $port, $target, $literal, $authority, $value], [$parsed->host, $parsed->port, $parsed->target, $parsed->literal, $parsed->authority(), $parsed->value]);
    }

    #[Test]
    public function aUrlOf2048BytesIsTheLongest(): void
    {
        $prefix = 'https://h.example/';

        self::assertSame(2048, strlen(EndpointUrl::parse($prefix . str_repeat('a', 2048 - strlen($prefix)))->value));

        $this->expectExceptionObject(InvalidUrlException::tooLong(2048));

        EndpointUrl::parse($prefix . str_repeat('a', 2049 - strlen($prefix)));
    }

    #[Test]
    public function aHostOf253BytesIsTheLongest(): void
    {
        $host = str_repeat(str_repeat('a', 62) . '.', 4) . 'b';

        self::assertSame(253, strlen($host));
        self::assertSame($host, EndpointUrl::parse('https://' . $host)->host);

        $this->expectExceptionObject(InvalidUrlException::malformedHost());

        EndpointUrl::parse('https://a' . $host);
    }

    /** @return iterable<string, array{string, InvalidUrlException}> */
    public static function invalid(): iterable
    {
        $scheme = InvalidUrlException::notHttps();
        $port = InvalidUrlException::portOutOfRange();

        yield 'http' => ['http://hooks.example.com/in', $scheme];
        yield 'no scheme' => ['hooks.example.com/in', $scheme];
        yield 'a scheme-relative URL' => ['//hooks.example.com/in', $scheme];
        yield 'another scheme' => ['ftp://hooks.example.com/', $scheme];
        yield 'one slash' => ['https:/hooks.example.com/', $scheme];
        yield 'a leading space' => [' https://hooks.example.com/', $scheme];
        yield 'credentials' => ['https://localhost:8080@hooks.example.com/', InvalidUrlException::holdsCredentials()];
        yield 'an at sign before the host' => ['https://@hooks.example.com/', InvalidUrlException::holdsCredentials()];
        yield 'a fragment' => ['https://hooks.example.com/in#part', InvalidUrlException::malformedPathOrQuery()];
        yield 'a fragment after the host' => ['https://hooks.example.com#part', InvalidUrlException::malformedPathOrQuery()];
        yield 'a space in the path' => ['https://hooks.example.com/a b', InvalidUrlException::malformedPathOrQuery()];
        yield 'beyond ASCII in the path' => ['https://hooks.example.com/ação', InvalidUrlException::malformedPathOrQuery()];
        yield 'a line break in the query' => ["https://hooks.example.com/?a=1\r\nX: y", InvalidUrlException::malformedPathOrQuery()];
        yield 'a backslash in the path' => ['https://hooks.example.com/a\b', InvalidUrlException::malformedPathOrQuery()];
        yield 'a broken percent-encoding' => ['https://hooks.example.com/%zz', InvalidUrlException::malformedPathOrQuery()];
        yield 'a percent at the end' => ['https://hooks.example.com/a%', InvalidUrlException::malformedPathOrQuery()];
        yield 'a percent with one digit' => ['https://hooks.example.com/a%2', InvalidUrlException::malformedPathOrQuery()];
        yield 'no host' => ['https:///in', InvalidUrlException::malformedHost()];
        yield 'an empty IPv6 literal' => ['https://[]/in', InvalidUrlException::malformedHost()];
        yield 'an IPv6 literal that is not one' => ['https://[fe80::1%25eth0]/', InvalidUrlException::malformedHost()];
        yield 'an IPv4 address in brackets' => ['https://[203.0.114.7]/', InvalidUrlException::malformedHost()];
        yield 'a short IPv4 form' => ['https://127.1/', InvalidUrlException::malformedHost()];
        yield 'a decimal IPv4 address' => ['https://2130706433/', InvalidUrlException::malformedHost()];
        yield 'a hexadecimal last label' => ['https://0x7f.0x0.0x0.0x1/', InvalidUrlException::malformedHost()];
        yield 'a bare 0x' => ['https://a.0x/', InvalidUrlException::malformedHost()];
        yield 'a leading zero in IPv4' => ['https://010.0.0.1/', InvalidUrlException::malformedHost()];
        yield 'five numeric labels' => ['https://1.2.3.4.5/', InvalidUrlException::malformedHost()];
        yield 'an underscore' => ['https://hooks_in.example.com/', InvalidUrlException::malformedHost()];
        yield 'a leading hyphen' => ['https://-hooks.example.com/', InvalidUrlException::malformedHost()];
        yield 'a trailing hyphen' => ['https://hooks-.example.com/', InvalidUrlException::malformedHost()];
        yield 'an empty label' => ['https://hooks..example.com/', InvalidUrlException::malformedHost()];
        yield 'a trailing dot' => ['https://hooks.example.com./', InvalidUrlException::malformedHost()];
        yield 'a label of 64 characters' => ['https://' . str_repeat('a', 64) . '.example/', InvalidUrlException::malformedHost()];
        yield 'beyond ASCII in the host' => ['https://ação.example/', InvalidUrlException::malformedHost()];
        yield 'a bracket in a name' => ['https://hooks]example.com/', InvalidUrlException::malformedHost()];
        yield 'two colons' => ['https://hooks.example.com:80:80/', InvalidUrlException::malformedHost()];
        yield 'an empty port' => ['https://hooks.example.com:/', $port];
        yield 'port 0' => ['https://hooks.example.com:0/', $port];
        yield 'a port with a leading zero' => ['https://hooks.example.com:0443/', $port];
        yield 'port 65536' => ['https://hooks.example.com:65536/', $port];
        yield 'six digits' => ['https://hooks.example.com:100000/', $port];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalid')]
    public function refusesWhatIsNotAStrictHttpsUrl(string $url, InvalidUrlException $expected): void
    {
        $this->expectExceptionObject($expected);

        EndpointUrl::parse($url);
    }
}
