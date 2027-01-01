<?php

declare(strict_types=1);

namespace Earjon\Database;

use Closure;
use Earjon\Database\Driver\DriverInterface;
use Earjon\Database\Query\QueryBuilder;
use PDO;
use PDOStatement;
use Throwable;

final class Connection implements ConnectionInterface
{
    /** @var list<Closure(QueryExecuted): void> */
    private array $listeners = [];

    private int $transactionDepth = 0;
    private ?float $slowQueryThresholdMilliseconds = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly DriverInterface $driver
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        if ($this->driver->name() === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    public function select(string $sql, array $bindings = []): array
    {
        $startedAt = hrtime(true);
        $statement = $this->prepareAndExecute($sql, $bindings);
        $rows = $statement->fetchAll();
        $this->dispatchQueryEvent($sql, $bindings, $startedAt, count($rows));

        return $rows;
    }

    public function execute(string $sql, array $bindings = []): int
    {
        $startedAt = hrtime(true);
        $statement = $this->prepareAndExecute($sql, $bindings);
        $affectedRows = $statement->rowCount();
        $this->dispatchQueryEvent($sql, $bindings, $startedAt, $affectedRows);

        return $affectedRows;
    }

    public function lastInsertId(?string $sequence = null): string|false
    {
        return $this->pdo->lastInsertId($sequence);
    }

    public function driver(): DriverInterface
    {
        return $this->driver;
    }

    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    public function transaction(callable $callback): mixed
    {
        $level = $this->transactionDepth;
        $savepoint = 'earjon_savepoint_' . $level;

        if ($level === 0) {
            $this->pdo->beginTransaction();
        } else {
            $this->pdo->exec('SAVEPOINT ' . $savepoint);
        }
        $this->transactionDepth++;

        try {
            $result = $callback($this);
            $this->transactionDepth = $level;

            if ($level === 0) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
            } else {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
                }
            }

            return $result;
        } catch (Throwable $exception) {
            $this->transactionDepth = $level;
            if ($level === 0) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } else {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
                }
            }

            throw $exception;
        }
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    public function listen(Closure $listener): void
    {
        $this->listeners[] = $listener;
    }

    public function setSlowQueryThreshold(?float $milliseconds): void
    {
        if ($milliseconds !== null && $milliseconds < 0) {
            throw new \InvalidArgumentException('Slow-query thresholds must be non-negative.');
        }
        $this->slowQueryThresholdMilliseconds = $milliseconds;
    }

    public function slowQueryThreshold(): ?float
    {
        return $this->slowQueryThresholdMilliseconds;
    }

    private function prepareAndExecute(string $sql, array $bindings): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($bindings);

        return $statement;
    }

    /**
     * @param array<string|int, mixed> $bindings
     */
    private function dispatchQueryEvent(string $sql, array $bindings, int $startedAt, int $rowCount): void
    {
        $durationMilliseconds = (hrtime(true) - $startedAt) / 1_000_000;
        $event = new QueryExecuted(
            $sql,
            $bindings,
            $durationMilliseconds,
            $rowCount,
            $this->slowQueryThresholdMilliseconds !== null
                && $durationMilliseconds >= $this->slowQueryThresholdMilliseconds
        );

        foreach ($this->listeners as $listener) {
            $listener($event);
        }
    }
}
