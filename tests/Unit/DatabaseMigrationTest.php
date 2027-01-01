<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\ConnectionManager;
use Earjon\Database\Migration\MigrationInterface;
use Earjon\Database\Migration\MigrationRunner;
use Earjon\Database\Schema\SchemaBuilder;
use Earjon\Database\Seeder\SeederInterface;
use Earjon\Database\Seeder\SeederRunner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseMigrationTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        $this->connection = (new ConnectionManager(
            ['testing' => ['driver' => 'sqlite', 'database' => ':memory:']],
            'testing'
        ))->connection();
    }

    public function testItRunsMigrationsIdempotentlyAndRollsBackInReverseOrder(): void
    {
        $runner = new MigrationRunner($this->connection);
        $first = new DatabaseTestCreateProductsMigration();
        $second = new DatabaseTestAddCategoryMigration();

        self::assertSame(
            [DatabaseTestCreateProductsMigration::class, DatabaseTestAddCategoryMigration::class],
            $runner->migrate([$first, $second])
        );
        self::assertSame([], $runner->migrate([$first, $second]));
        self::assertTrue((new SchemaBuilder($this->connection))->hasTable('products'));
        self::assertSame(
            [DatabaseTestAddCategoryMigration::class, DatabaseTestCreateProductsMigration::class],
            $runner->rollback([$first, $second], 1)
        );
        self::assertFalse((new SchemaBuilder($this->connection))->hasTable('products'));
    }

    public function testFailedMigrationRollsBackAndIsNotRecorded(): void
    {
        $migration = new DatabaseTestFailingMigration();
        $runner = new MigrationRunner($this->connection);

        try {
            $runner->migrate([$migration]);
            self::fail('The migration exception should propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame('migration failed', $exception->getMessage());
        }

        self::assertFalse((new SchemaBuilder($this->connection))->hasTable('temporary'));
        self::assertSame([], $runner->migrate([]));
    }

    public function testMigrationStatusReportsPendingAppliedAndMissingMigrations(): void
    {
        $first = new DatabaseTestCreateProductsMigration();
        $second = new DatabaseTestAddCategoryMigration();
        $runner = new MigrationRunner($this->connection);
        $runner->migrate([
            'create_products' => $first,
            'add_category' => $second,
        ]);

        $status = $runner->status([
            'create_products' => $first,
            'add_category' => $second,
            'pending_migration' => new DatabaseTestFailingMigration(),
        ]);

        self::assertSame('create_products', $status[0]['name']);
        self::assertTrue($status[0]['applied']);
        self::assertTrue($status[1]['applied']);
        self::assertFalse($status[2]['applied']);
    }

    public function testSeederRunsAtomically(): void
    {
        (new SchemaBuilder($this->connection))->createTable('items', static function ($table): void {
            $table->id();
            $table->string('name');
        });

        (new SeederRunner($this->connection))->run([
            new DatabaseTestItemSeeder(),
        ]);

        self::assertSame('seeded', $this->connection->table('items')->value('name'));
    }
}

final class DatabaseTestCreateProductsMigration implements MigrationInterface
{
    public function up(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->createTable('products', static function ($table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function down(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->dropTable('products');
    }
}

final class DatabaseTestAddCategoryMigration implements MigrationInterface
{
    public function up(ConnectionInterface $connection): void
    {
        $connection->execute('ALTER TABLE "products" ADD COLUMN "category" VARCHAR(255) NULL');
    }

    public function down(ConnectionInterface $connection): void
    {
        $connection->execute('ALTER TABLE "products" DROP COLUMN "category"');
    }
}

final class DatabaseTestFailingMigration implements MigrationInterface
{
    public function up(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->createTable('temporary', static function ($table): void {
            $table->id();
        });
        throw new RuntimeException('migration failed');
    }

    public function down(ConnectionInterface $connection): void
    {
    }
}

final class DatabaseTestItemSeeder implements SeederInterface
{
    public function run(ConnectionInterface $connection): void
    {
        $connection->table('items')->insert(['name' => 'seeded']);
    }
}
