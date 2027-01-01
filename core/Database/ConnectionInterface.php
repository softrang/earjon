<?php

declare(strict_types=1);

namespace Earjon\Database;

use Closure;
use Earjon\Database\Driver\DriverInterface;
use Earjon\Database\Query\QueryBuilder;

interface ConnectionInterface
{
    /** @param array<string|int, mixed> $bindings
     *  @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array;

    /** @param array<string|int, mixed> $bindings */
    public function execute(string $sql, array $bindings = []): int;

    public function lastInsertId(?string $sequence = null): string|false;

    public function driver(): DriverInterface;

    public function table(string $table): QueryBuilder;

    public function transaction(callable $callback): mixed;

    public function inTransaction(): bool;

    /** @param Closure(QueryExecuted): void $listener */
    public function listen(Closure $listener): void;

    public function setSlowQueryThreshold(?float $milliseconds): void;

    public function slowQueryThreshold(): ?float;
}
