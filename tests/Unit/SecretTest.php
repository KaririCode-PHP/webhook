<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit;

use KaririCode\Webhook\Exception\InvalidSecretException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use KaririCode\Webhook\Secret;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SensitiveParameter;

#[CoversClass(Secret::class)]
final class SecretTest extends TestCase
{
    /** The secret of the Standard Webhooks reference test vector: 24 bytes. */
    private const string REFERENCE = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    #[Test]
    public function signsTheReferenceTestVector(): void
    {
        $signature = Secret::fromString(self::REFERENCE)->sign('msg_p5jXN8AQM9LWM0D4loKWxJek.1614265330.{"test": 2432232314}');

        self::assertSame('g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=', $signature);
    }

    #[Test]
    public function thePrefixMayBeLeftOut(): void
    {
        self::assertSame(self::REFERENCE, Secret::fromString('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw')->reveal());
        self::assertSame(self::REFERENCE, Secret::fromString(self::REFERENCE)->reveal());
    }

    #[Test]
    public function bytesRoundTripThroughReveal(): void
    {
        $bytes = random_bytes(40);

        self::assertSame('whsec_' . base64_encode($bytes), Secret::fromBytes($bytes)->reveal());
        self::assertSame('whsec_' . base64_encode(str_repeat('k', 24)), Secret::fromBytes(str_repeat('k', 24))->reveal());
        self::assertSame('whsec_' . base64_encode(str_repeat('k', 64)), Secret::fromBytes(str_repeat('k', 64))->reveal());
        self::assertSame(Secret::fromBytes($bytes)->sign('x'), Secret::fromString(Secret::fromBytes($bytes)->reveal())->sign('x'));
    }

    #[Test]
    public function generateDrawsThirtyTwoBytesByDefault(): void
    {
        $first = Secret::generate();
        $second = Secret::generate();

        self::assertSame(32, strlen((string) base64_decode(substr($first->reveal(), 6), true)));
        self::assertNotSame($first->reveal(), $second->reveal());
        self::assertSame(24, strlen((string) base64_decode(substr(Secret::generate(24)->reveal(), 6), true)));
        self::assertSame(64, strlen((string) base64_decode(substr(Secret::generate(64)->reveal(), 6), true)));
    }

    /** @return iterable<string, array{int}> */
    public static function lengthsOutOfBounds(): iterable
    {
        yield '23 bytes' => [23];
        yield '65 bytes' => [65];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('lengthsOutOfBounds')]
    public function aSecretIsTwentyFourToSixtyFourBytes(int $length): void
    {
        foreach ([static fn(): Secret => Secret::generate($length), static fn(): Secret => Secret::fromBytes(str_repeat('k', $length)), static fn(): Secret => Secret::fromString('whsec_' . base64_encode(str_repeat('k', $length)))] as $build) {
            try {
                $build();
                self::fail('a secret of ' . $length . ' bytes was accepted');
            } catch (WebhookConfigurationException $e) {
                self::assertEquals(InvalidSecretException::outOfRange(24, 64), $e);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function notBase64(): iterable
    {
        yield 'empty' => [''];
        yield 'only the prefix' => ['whsec_'];
        yield 'a space inside' => ['whsec_MfKQ9r8GKYqr TwjUPD8ILPZIo2LaLaSw'];
        yield 'base64url characters' => ['whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2La_a-w'];
        yield 'too much padding' => ['whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw==='];
        yield 'another prefix' => ['whsk_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notBase64')]
    public function aSecretThatIsNotBase64IsRefused(string $secret): void
    {
        $this->expectExceptionObject(InvalidSecretException::outOfRange(24, 64));

        Secret::fromString($secret);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theBytesStayOutOfDumps(): void
    {
        $secret = Secret::fromString(self::REFERENCE);
        $dumps = print_r($secret, true) . var_export($secret, true) . json_encode((array) $secret);

        ob_start();
        var_dump($secret);
        $dumps .= (string) ob_get_clean();

        self::assertStringNotContainsString('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', $dumps);
        self::assertStringNotContainsString((string) base64_decode('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', true), $dumps);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSecretCannotBeSerialized(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Serialization of 'SensitiveParameterValue' is not allowed");

        serialize(Secret::generate());
    }

    #[Test]
    public function theFactoriesMarkTheirSecretArgumentSensitive(): void
    {
        foreach (['fromString', 'fromBytes'] as $factory) {
            $parameter = new ReflectionMethod(Secret::class, $factory)->getParameters()[0];

            self::assertCount(1, $parameter->getAttributes(SensitiveParameter::class), $factory . ' hides its argument from stack traces');
        }
    }
}
