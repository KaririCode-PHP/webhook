<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Conformance;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Webhook\Exception\WebhookCode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * WebhookCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-007).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function webhookCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(WebhookCode::class);

        self::assertSame('WH', $table->prefix);
        self::assertSame([4100, 4199], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/webhook |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/webhook');
        self::assertMatchesRegularExpression('/\A\| 4100–4199 \| WH \| kariricode\/webhook \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'a message and its request' => [4100, 4119],
            'the configuration' => [4120, 4139],
            'verification' => [4140, 4159],
            'the HTTP exchange' => [4160, 4179],
            "the endpoint's answer" => [4180, 4199],
        ];

        foreach (WebhookCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
