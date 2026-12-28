<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Delivery;

use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Core\Delivery\StreamSender;
use KaririCode\Webhook\Core\Delivery\WebhookRequest;
use KaririCode\Webhook\Exception\AddressRejectedException;
use KaririCode\Webhook\Exception\InvalidCaFileException;
use KaririCode\Webhook\Exception\InvalidTimeoutException;
use KaririCode\Webhook\Exception\UnresolvedHostException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use KaririCode\Webhook\Tests\Support\StaticResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What the sender decides before it opens a connection. */
#[CoversClass(StreamSender::class)]
final class StreamSenderTest extends TestCase
{
    /** @return iterable<string, array{float}> */
    public static function timeoutsOutOfBounds(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-1.0];
        yield 'over 30 seconds' => [30.001];
        yield 'not a number' => [NAN];
        yield 'infinite' => [INF];
    }

    #[Test]
    #[DataProvider('timeoutsOutOfBounds')]
    public function theTimeoutIsAboveZeroAndAtMostThirtySeconds(float $timeout): void
    {
        $this->expectExceptionObject(InvalidTimeoutException::outOfRange(30.0));

        new StreamSender(timeoutSeconds: $timeout);
    }

    #[Test]
    public function theBoundsOfTheTimeoutAreAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        new StreamSender(timeoutSeconds: 30.0);
        new StreamSender(timeoutSeconds: 0.001);
    }

    #[Test]
    public function aCaFileMustBeAReadableFile(): void
    {
        foreach ([__DIR__ . '/missing.pem', __DIR__] as $caFile) {
            try {
                new StreamSender(caFile: $caFile);
                self::fail($caFile . ' was accepted as a CA file');
            } catch (WebhookConfigurationException $e) {
                self::assertEquals(InvalidCaFileException::unreadable(), $e);
            }
        }

        self::assertInstanceOf(StreamSender::class, new StreamSender(caFile: __FILE__));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNameWithoutAddressesIsUnresolved(): void
    {
        $this->expectExceptionObject(UnresolvedHostException::noAddress());

        new StreamSender(resolver: new StaticResolver([]))->send(self::request('https://hooks.example.com/in'));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function answersWithARefusedAddress(): iterable
    {
        yield 'a private address' => [['10.0.0.1']];
        yield 'a private address after a public one' => [['203.0.114.7', '10.0.0.1']];
        yield 'loopback, as DNS rebinding would answer' => [['127.0.0.1']];
        yield 'IPv6 loopback' => [['::1']];
        yield 'IPv4-mapped metadata service' => [['::ffff:169.254.169.254']];
    }

    /** @param list<string> $addresses */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('answersWithARefusedAddress')]
    public function anyRefusedAddressOfTheNameStopsTheAttempt(array $addresses): void
    {
        $this->expectExceptionObject(AddressRejectedException::notPermitted());

        new StreamSender(resolver: new StaticResolver(['hooks.example.com' => $addresses]))->send(self::request('https://hooks.example.com/in'));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedLiterals(): iterable
    {
        yield 'IPv4 loopback' => ['https://127.0.0.1:8080/in'];
        yield 'the metadata service' => ['https://169.254.169.254/latest/meta-data/'];
        yield 'IPv6 loopback' => ['https://[::1]/in'];
        yield 'a unique local address' => ['https://[fd00::1]/in'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refusedLiterals')]
    public function anAddressInTheUrlIsCheckedWithoutALookup(string $url): void
    {
        $resolver = new StaticResolver([]);

        try {
            new StreamSender(resolver: $resolver)->send(self::request($url));
            self::fail('a refused address was contacted');
        } catch (AddressRejectedException $e) {
            self::assertEquals(AddressRejectedException::notPermitted(), $e);
        }

        self::assertSame(0, $resolver->lookups);
    }

    private static function request(string $url): WebhookRequest
    {
        return new WebhookRequest(EndpointUrl::parse($url), ['webhook-id' => 'msg_1'], '{}');
    }
}
