<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Network;

use KaririCode\Webhook\Network\SystemResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemResolver::class)]
final class SystemResolverTest extends TestCase
{
    #[Test]
    public function resolvesNamesOfTheHostsFile(): void
    {
        self::assertContains('127.0.0.1', new SystemResolver()->resolve('localhost'));
    }

    #[Test]
    public function aNameThatCannotExistResolvesToNothing(): void
    {
        self::assertSame([], new SystemResolver()->resolve('webhook.invalid'));
    }

    #[Test]
    public function aLookupThatFailsWithAWarningResolvesToNothingQuietly(): void
    {
        self::assertSame([], new SystemResolver()->resolve(''));
    }

    #[Test]
    public function anAddressResolvesToItselfOnce(): void
    {
        self::assertSame(['127.0.0.1'], new SystemResolver()->resolve('127.0.0.1'));
    }
}
