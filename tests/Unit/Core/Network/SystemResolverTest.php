<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Core\Network;

use KaririCode\Webhook\Core\Network\SystemResolver;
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
        error_clear_last();

        self::assertSame([], new SystemResolver()->resolve(str_repeat('a', 300)));
        self::assertSame([], new SystemResolver()->resolve(''));
        self::assertNull(error_get_last(), 'the warnings of the lookups stay inside');
    }

    #[Test]
    public function theErrorHandlerIsRestoredEvenWhenALookupThrows(): void
    {
        $before = set_error_handler(null);
        restore_error_handler();

        try {
            new SystemResolver()->resolve("hooks\0.example.com");
            self::fail('a name with a NUL byte was looked up');
        } catch (\ValueError) {
        }

        $after = set_error_handler(null);
        restore_error_handler();

        self::assertSame($before, $after);
    }

    #[Test]
    public function anAddressResolvesToItselfOnce(): void
    {
        self::assertSame(['127.0.0.1'], new SystemResolver()->resolve('127.0.0.1'));
    }
}
