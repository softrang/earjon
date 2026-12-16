<?php

declare(strict_types=1);

namespace Earjon\Tests\Integration;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\ConnectionManager;
use Earjon\Database\ORM\Model;
use Earjon\Database\Schema\SchemaBuilder;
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
        IntegrationDatabaseRecord::useTable($tableName);

        try {
            $schema->createTable($tableName, static function ($table): void {
                $table->id();
                $table->string('name');
                $table->integer('active');
            });

            $name = "Ada' OR 1 = 1 --";
            $record = new IntegrationDatabaseRecord($connection, ['name' => $name, 'active' => 1]);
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

            try {
                $connection->transaction(function (ConnectionInterface $transaction) use ($tableName): void {
                    $transaction->table($tableName)->insert(['name' => 'rollback-check', 'active' => 0]);
                    throw new RuntimeException('integration rollback');
                });
                self::fail('The transaction callback should propagate its exception.');
            } catch (RuntimeException $exception) {
                self::assertSame('integration rollback', $exception->getMessage());
            }

            self::assertSame(1, IntegrationDatabaseRecord::query($connection)->count());
        } finally {
            $schema->dropTable($tableName);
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
    protected static array $fillable = ['name', 'active'];

    public static function useTable(string $table): void
    {
        static::$table = $table;
    }
}
