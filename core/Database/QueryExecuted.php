<?php

declare(strict_types=1);

namespace Earjon\Database;

final class QueryExecuted
{
    /**
     * @param array<string|int, mixed> $bindings
     */
    public function __construct(
        public readonly string $sql,
        public readonly array $bindings,
        public readonly float $durationMilliseconds,
        public readonly int $rowCount,
        public readonly bool $slow = false
    ) {
    }
}
