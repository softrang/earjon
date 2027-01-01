# Database

EARJON uses PDO connections and database-driver classes for SQLite, MySQL, and PostgreSQL.

## Connections

Use `ConnectionManager` to configure named connections:

```php
use Earjon\Database\ConnectionManager;

$manager = new ConnectionManager([
    'default' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
    ],
], 'default');

$connection = $manager->connection();
```

All query-builder values use parameter binding. Table and column names are identifier-validated and quoted by the selected dialect.

## Query builder

```php
$rows = $connection->table('users')
    ->where('active', true)
    ->orderBy('name')
    ->limit(20)
    ->get();

$connection->table('users')
    ->where('id', $id)
    ->update(['name' => 'Ada']);
```

Unbounded `update()` and `delete()` operations are rejected.

## Transactions

```php
$connection->transaction(function ($connection): void {
    $connection->table('users')->insert(['name' => 'Ada']);
});
```

Nested transactions use named savepoints and roll back the inner savepoint on exceptions.

## Query logging and profiling

```php
use Earjon\Database\QueryProfiler;

$profiler = new QueryProfiler($connection);
$connection->setSlowQueryThreshold(100);

$rows = $connection->table('users')->get();
$slowQueries = $profiler->slowQueries();
$repeatedQueries = $profiler->potentialNPlusOneQueries();
```

Repeated SQL can indicate an N+1 query pattern, but the profiler does not automatically rewrite or block application queries.
