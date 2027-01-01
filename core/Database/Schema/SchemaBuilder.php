<?php

declare(strict_types=1);

namespace Earjon\Database\Schema;

use Closure;
use Earjon\Database\ConnectionInterface;

final class SchemaBuilder
{
    public function __construct(private readonly ConnectionInterface $connection)
    {
    }

    public function createTable(string $name, Closure $define): void
    {
        $driver = $this->connection->driver();
        $driver->quoteIdentifier($name);
        $blueprint = new TableBlueprint($driver);
        $define($blueprint);

        $sql = 'CREATE TABLE IF NOT EXISTS ' . $driver->quoteIdentifier($name)
            . ' (' . $blueprint->compile() . ')';
        $this->connection->execute($sql);
    }

    public function dropTable(string $name): void
    {
        $driver = $this->connection->driver();
        $this->connection->execute('DROP TABLE IF EXISTS ' . $driver->quoteIdentifier($name));
    }

    public function hasTable(string $name): bool
    {
        $driver = $this->connection->driver();
        $driver->quoteIdentifier($name);
        [$sql, $bindings] = $driver->tableExistsQuery($name);

        return $this->connection->select($sql, $bindings) !== [];
    }
}
