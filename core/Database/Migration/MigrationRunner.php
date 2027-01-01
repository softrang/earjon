<?php

declare(strict_types=1);

namespace Earjon\Database\Migration;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\Schema\SchemaBuilder;
use InvalidArgumentException;
use RuntimeException;

final class MigrationRunner
{
    private const TABLE = '_earjon_migrations';

    public function __construct(private readonly ConnectionInterface $connection)
    {
    }

    /**
     * @param iterable<MigrationInterface>|array<string, MigrationInterface> $migrations
     * @return list<string> Names of migrations applied in this run.
     */
    public function migrate(iterable $migrations): array
    {
        $this->ensureRepository();
        $available = $this->normalizeMigrations($migrations);
        $applied = $this->connection->select(
            'SELECT migration, batch, sequence FROM '
                . $this->connection->driver()->quoteIdentifier(self::TABLE)
        );
        $appliedNames = [];
        $batch = 0;
        $sequence = 0;
        foreach ($applied as $row) {
            $appliedNames[$row['migration']] = true;
            $batch = max($batch, (int) $row['batch']);
            $sequence = max($sequence, (int) $row['sequence']);
        }

        $pending = array_diff_key($available, $appliedNames);
        if ($pending === []) {
            return [];
        }

        $batch++;
        $sequence++;
        $appliedThisRun = [];
        $table = $this->connection->driver()->quoteIdentifier(self::TABLE);
        foreach ($pending as $name => $migration) {
            $currentSequence = $sequence++;
            $this->connection->transaction(function (ConnectionInterface $connection) use (
                $migration,
                $name,
                $batch,
                $currentSequence,
                $table
            ): void {
                $migration->up($connection);
                $connection->execute(
                    'INSERT INTO ' . $table
                        . ' (migration, batch, sequence) VALUES (:migration, :batch, :sequence)',
                    [
                        ':migration' => $name,
                        ':batch' => $batch,
                        ':sequence' => $currentSequence,
                    ]
                );
            });
            $appliedThisRun[] = $name;
        }

        return $appliedThisRun;
    }

    /**
     * @param iterable<MigrationInterface>|array<string, MigrationInterface> $migrations
     * @return list<string> Names of migrations rolled back.
     */
    public function rollback(iterable $migrations, int $steps = 1): array
    {
        if ($steps < 1) {
            throw new InvalidArgumentException('Rollback steps must be at least one.');
        }

        $this->ensureRepository();
        $available = $this->normalizeMigrations($migrations);
        $rows = $this->connection->select(
            'SELECT migration, batch, sequence FROM '
                . $this->connection->driver()->quoteIdentifier(self::TABLE)
                . ' ORDER BY sequence DESC'
        );
        if ($rows === []) {
            return [];
        }

        $lastBatch = (int) $rows[0]['batch'];
        $minimumBatch = max(1, $lastBatch - $steps + 1);
        $toRollback = array_values(array_filter(
            $rows,
            static fn (array $row): bool => (int) $row['batch'] >= $minimumBatch
        ));
        foreach ($toRollback as $row) {
            if (!isset($available[$row['migration']])) {
                throw new RuntimeException(sprintf(
                    'Migration "%s" has been applied but was not provided for rollback.',
                    $row['migration']
                ));
            }
        }

        $table = $this->connection->driver()->quoteIdentifier(self::TABLE);
        $rolledBack = [];
        foreach ($toRollback as $row) {
            $name = $row['migration'];
            $migration = $available[$name];
            $this->connection->transaction(function (ConnectionInterface $connection) use (
                $migration,
                $name,
                $table
            ): void {
                $migration->down($connection);
                $connection->execute(
                    'DELETE FROM ' . $table . ' WHERE migration = :migration',
                    [':migration' => $name]
                );
            });
            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * @param iterable<MigrationInterface>|array<string, MigrationInterface> $migrations
     * @return list<array{name: string, applied: bool, batch: ?int}>
     */
    public function status(iterable $migrations): array
    {
        $this->ensureRepository();
        $available = $this->normalizeMigrations($migrations);
        $rows = $this->connection->select(
            'SELECT migration, batch FROM '
                . $this->connection->driver()->quoteIdentifier(self::TABLE)
        );
        $applied = [];
        foreach ($rows as $row) {
            $applied[(string) $row['migration']] = (int) $row['batch'];
        }

        $status = [];
        foreach (array_keys($available) as $name) {
            $batch = $applied[$name] ?? null;
            $status[] = [
                'name' => $name,
                'applied' => $batch !== null,
                'batch' => $batch,
            ];
        }
        foreach ($applied as $name => $batch) {
            if (!isset($available[$name])) {
                $status[] = [
                    'name' => $name,
                    'applied' => true,
                    'batch' => $batch,
                    'missing' => true,
                ];
            }
        }

        return $status;
    }

    /**
     * @param iterable<MigrationInterface>|array<string, MigrationInterface> $migrations
     * @return array<string, MigrationInterface>
     */
    private function normalizeMigrations(iterable $migrations): array
    {
        $normalized = [];
        foreach ($migrations as $name => $migration) {
            if (!$migration instanceof MigrationInterface) {
                throw new InvalidArgumentException('Every migration must implement MigrationInterface.');
            }
            $migrationName = is_string($name) ? $name : $migration::class;
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\.-]*$/D', $migrationName) !== 1) {
                throw new InvalidArgumentException(sprintf('Migration name "%s" is invalid.', $migrationName));
            }
            if (isset($normalized[$migrationName])) {
                throw new InvalidArgumentException(sprintf('Migration "%s" was supplied more than once.', $migrationName));
            }
            $normalized[$migrationName] = $migration;
        }

        return $normalized;
    }

    private function ensureRepository(): void
    {
        $schema = new SchemaBuilder($this->connection);
        $schema->createTable(self::TABLE, static function ($table): void {
            $table->string('migration', 255)->primaryKey('migration');
            $table->integer('batch');
            $table->integer('sequence');
        });
    }
}
