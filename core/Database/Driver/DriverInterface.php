<?php

declare(strict_types=1);

namespace Earjon\Database\Driver;

interface DriverInterface
{
    public function name(): string;

    public function quoteIdentifier(string $identifier): string;

    public function quoteSimpleIdentifier(string $identifier): string;

    public function quoteColumn(string $column): string;

    public function autoIncrementPrimaryKey(string $quotedName): string;

    public function limitOffset(?int $limit, int $offset): string;

    /** @return array{string, array<string, mixed>} */
    public function tableExistsQuery(string $table): array;
}
