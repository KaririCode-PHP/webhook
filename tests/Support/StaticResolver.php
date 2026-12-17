<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Support;

use KaririCode\Webhook\Core\Network\Resolver;
use Override;

/** A resolver with fixed answers, which counts its lookups. */
final class StaticResolver implements Resolver
{
    public int $lookups = 0;

    /** @param array<string, list<string>> $answers host => addresses */
    public function __construct(private readonly array $answers) {}

    #[Override]
    public function resolve(string $host): array
    {
        ++$this->lookups;

        return $this->answers[$host] ?? [];
    }
}
