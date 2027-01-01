<?php

declare(strict_types=1);

namespace Earjon\Tests\Integration;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\ConnectionManager;
use Earjon\Database\ORM\Model;
use Earjon\Database\Schema\SchemaBuilder;
use Earjon\Database\Migration\MigrationInterface;
use Earjon\Database\Migration\MigrationRunner;
use Earjon\Database\Seeder\SeederInterface;
use Earjon\Database\Seeder\SeederRunner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseDriverIntegrationTest extends TestCase
{
    public function testSqliteOrmQueriesAndTransactions(): void
    {
        $database = getenv('EARJON_TEST_SQLITE_DATABASE');
        $configuration = [
            'driver' => 'sqlite',
            'database' => $database === false || $database === '' ? ':memory:' : $database,
        ];

        $this->exerciseDriver('sqlite', $configuration);
    }

    public function testMySqlOrmQueriesAndTransactionsWhenConfigured(): void
    {
        $configuration = $this->serverConfiguration('mysql');
        if ($configuration === null) {
            self::markTestSkipped('Set EARJON_TEST_MYSQL_DATABASE to enable MySQL integration tests.');
        }

        $this->exerciseDriver('mysql', $configuration);
    }

    public function testPostgreSqlOrmQueriesAndTransactionsWhenConfigured(): void
    {
        $configuration = $this->serverConfiguration('pgsql');
        if ($configuration === null) {
            self::markTestSkipped('Set EARJON_TEST_POSTGRES_DATABASE to enable PostgreSQL integration tests.');
        }

        $this->exerciseDriver('pgsql', $configuration);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function exerciseDriver(string $driver, array $configuration): void
    {
        $connection = (new ConnectionManager(['integration' => $configuration], 'integration'))->connection();
        $schema = new SchemaBuilder($connection);
        $tableName = 'earjon_it_' . bin2hex(random_bytes(6));
        $groupTableName = 'earjon_it_group_' . bin2hex(random_bytes(6));
        $seedTableName = 'earjon_it_seed_' . bin2hex(random_bytes(6));
        $migrationTableName = 'earjon_it_migration_' . bin2hex(random_bytes(6));
        $migrationName = null;
        IntegrationDatabaseRecord::useTable($tableName);
        IntegrationDatabaseGroup::useTable($groupTableName);

        try {
            $schema->createTable($groupTableName, static function ($table): void {
                $table->id();
                $table->string('name');
            });
            $schema->createTable($tableName, static function ($table): void {
                $table->id();
                $table->string('name');
                $table->integer('active');
                $table->integer('group_id', true);
            });

            $group = new IntegrationDatabaseGroup($connection, ['name' => 'Integration']);
            self::assertTrue($group->save());

            $name = "Ada' OR 1 = 1 --";
            $record = new IntegrationDatabaseRecord($connection, [
                'name' => $name,
                'active' => 1,
                'group_id' => $group->get('id'),
            ]);
            self::assertTrue($record->save());
            self::assertNotNull($record->get('id'));

            $found = IntegrationDatabaseRecord::query($connection)->where('name', $name)->first();
            self::assertInstanceOf(IntegrationDatabaseRecord::class, $found);
            self::assertSame($name, $found->get('name'));
            self::assertSame(1, IntegrationDatabaseRecord::query($connection)->count());
            self::assertSame(
                0,
                $connection->table($tableName)->where('name', "Ada' OR 1 = 1 --'")->count()
            );

            $found->set('active', 0)->save();
            $found->refresh();
            self::assertEquals(0, $found->get('active'));

            $related = $found->belongsTo(IntegrationDatabaseGroup::class, 'group_id');
            self::assertInstanceOf(IntegrationDatabaseGroup::class, $related);
            self::assertCount(1, $related->hasMany(IntegrationDatabaseRecord::class, 'group_id')->get());
            self::assertSame(1, IntegrationDatabaseRecord::query($connection)->paginate(1, 10)->total());

            $nestedSavepoint = $connection->transaction(function (ConnectionInterface $outer) use ($tableName): string {
                $outer->table($tableName)->insert(['name' => 'outer-savepoint', 'active' => 1]);
                try {
                    $outer->transaction(function (ConnectionInterface $inner) use ($tableName): void {
                        $inner->table($tableName)->insert(['name' => 'nested-savepoint', 'active' => 1]);
                        throw new RuntimeException('nested rollback');
                    });
                } catch (RuntimeException $exception) {
                    self::assertSame('nested rollback', $exception->getMessage());
                }
                return 'outer';
            });
            self::assertSame('outer', $nestedSavepoint);
            self::assertSame(0, $connection->table($tableName)->where('name', 'nested-savepoint')->count());

            try {
                $connection->transaction(function (ConnectionInterface $transaction) use ($tableName): void {
                    $transaction->table($tableName)->insert(['name' => 'rollback-check', 'active' => 0]);
                    throw new RuntimeException('integration rollback');
                });
                self::fail('The transaction callback should propagate its exception.');
            } catch (RuntimeException $exception) {
                self::assertSame('integration rollback', $exception->getMessage());
            }

            self::assertSame(2, IntegrationDatabaseRecord::query($connection)->count());

            $migrationTable = $migrationTableName;
            $migrationName = 'earjon_it_' . bin2hex(random_bytes(6));
            IntegrationDatabaseMigration::useTable($migrationTable);
            $runner = new MigrationRunner($connection);
            $migration = new IntegrationDatabaseMigration();
            self::assertSame([$migrationName], $runner->migrate([$migrationName => $migration]));
            self::assertTrue((new SchemaBuilder($connection))->hasTable($migrationTable));
            self::assertSame(
                [$migrationName],
                $runner->rollback([$migrationName => $migration], 1)
            );
            self::assertFalse((new SchemaBuilder($connection))->hasTable($migrationTable));

            $schema->createTable($seedTableName, static function ($table): void {
                $table->id();
                $table->string('name');
            });
            IntegrationDatabaseSeeder::useTable($seedTableName);
            (new SeederRunner($connection))->run([new IntegrationDatabaseSeeder()]);
            self::assertSame('seeded', $connection->table($seedTableName)->value('name'));
            $schema->dropTable($seedTableName);
        } finally {
            $schema->dropTable($tableName);
            $schema->dropTable($groupTableName);
            $schema->dropTable($seedTableName);
            $schema->dropTable($migrationTableName);
            if ($migrationName !== null
                && (new SchemaBuilder($connection))->hasTable('_earjon_migrations')) {
                $connection->table('_earjon_migrations')
                    ->where('migration', $migrationName)
                    ->delete();
            }
        }
    }

    /** @return array<string, mixed>|null */
    private function serverConfiguration(string $driver): ?array
    {
        $prefix = $driver === 'mysql' ? 'EARJON_TEST_MYSQL' : 'EARJON_TEST_POSTGRES';
        $database = getenv($prefix . '_DATABASE');
        if ($database === false || $database === '') {
            return null;
        }

        $defaultPort = $driver === 'mysql' ? 3306 : 5432;
        $portValue = getenv($prefix . '_PORT');
        $port = $portValue === false || $portValue === '' ? $defaultPort : filter_var($portValue, FILTER_VALIDATE_INT);
        if (!is_int($port) || $port < 1 || $port > 65535) {
            self::fail(sprintf('%s_PORT must be an integer between 1 and 65535.', $prefix));
        }

        return [
            'driver' => $driver,
            'host' => $this->environmentValue($prefix . '_HOST', '127.0.0.1'),
            'port' => $port,
            'database' => $database,
            'username' => $this->environmentValue($prefix . '_USERNAME', ''),
            'password' => $this->environmentValue($prefix . '_PASSWORD', ''),
        ];
    }

    private function environmentValue(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false ? $default : $value;
    }
}

final class IntegrationDatabaseRecord extends Model
{
    protected static ?string $table = null;
    protected static array $fillable = ['name', 'active', 'group_id'];

    public static function useTable(string $table): void
    {
        static::$table = $table;
    }
}

final class IntegrationDatabaseGroup extends Model
{
    protected static ?string $table = null;
    protected static array $fillable = ['name'];

    public static function useTable(string $table): void
    {
        static::$table = $table;
    }
}

final class IntegrationDatabaseMigration implements MigrationInterface
{
    private static ?string $table = null;

    public static function useTable(string $table): void
    {
        static::$table = $table;
    }

    public function up(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->createTable(
            static::$table ?? 'earjon_it_migration',
            static function ($table): void {
                $table->id();
                $table->string('name');
            }
        );
    }

    public function down(ConnectionInterface $connection): void
    {
        (new SchemaBuilder($connection))->dropTable(
            static::$table ?? 'earjon_it_migration'
        );
    }
}

final class IntegrationDatabaseSeeder implements SeederInterface
{
    private static ?string $table = null;

    public static function useTable(string $table): void
    {
        static::$table = $table;
    }

    public function run(ConnectionInterface $connection): void
    {
        $connection->table(static::$table ?? 'earjon_it_seed')
            ->insert(['name' => 'seeded']);
    }
}
