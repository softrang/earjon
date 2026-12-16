<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Database\Connection;
use Earjon\Database\ConnectionInterface;
use Earjon\Database\ConnectionManager;
use Earjon\Database\DatabaseServiceProvider;
use Earjon\Database\Driver\MySqlDriver;
use Earjon\Database\Driver\PostgreSqlDriver;
use Earjon\Database\Query\QueryBuilder;
use Earjon\Database\QueryExecuted;
use Earjon\Database\Schema\SchemaBuilder;
use InvalidArgumentException;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseConnectionTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        $manager = new ConnectionManager(
            ['testing' => ['driver' => 'sqlite', 'database' => ':memory:']],
            'testing'
        );
        $this->connection = $manager->connection();

        (new SchemaBuilder($this->connection))->createTable('users', static function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('active');
            $table->timestamp('deleted_at');
        });
    }

    public function testItUsesPreparedQueriesAndSupportsPaginationAndDatabaseEvents(): void
    {
        $this->connection->table('users')->insert(['name' => 'Ada', 'active' => 1]);
        $this->connection->table('users')->insert(['name' => 'Grace', 'active' => 1]);
        $events = [];
        $this->connection->listen(static function (QueryExecuted $event) use (&$events): void {
            $events[] = $event;
        });

        self::assertSame(
            0,
            $this->connection->table('users')->where('name', "Ada' OR 1 = 1 --")->count()
        );
        $paginator = $this->connection->table('users')
            ->where('active', 1)
            ->orderBy('id')
            ->paginate(1, 1);

        self::assertSame(2, $paginator->total());
        self::assertCount(1, $paginator->items());
        self::assertTrue($paginator->hasMorePages());
        self::assertSame('Ada', $paginator->items()[0]['name']);
        self::assertNotEmpty($events);
        self::assertInstanceOf(QueryExecuted::class, $events[array_key_last($events)]);
        self::assertGreaterThanOrEqual(0, $events[array_key_last($events)]->durationMilliseconds);
    }

    public function testItSupportsNullAndEmptyInConditions(): void
    {
        $this->connection->table('users')->insert(['name' => 'Ada', 'active' => 1]);

        self::assertSame(
            0,
            $this->connection->table('users')->whereIn('id', [])->count()
        );
        self::assertSame(
            1,
            $this->connection->table('users')->whereNotIn('id', [])->count()
        );
        self::assertSame(
            1,
            $this->connection->table('users')->whereNull('deleted_at')->count()
        );
        self::assertSame(
            0,
            $this->connection->table('users')->where('deleted_at', '!=', null)->count()
        );
    }

    public function testItUpdatesAndDeletesScopedRowsAndCanJoinQuotedColumns(): void
    {
        (new SchemaBuilder($this->connection))->createTable('profiles', static function ($table): void {
            $table->id();
            $table->integer('user_id');
            $table->string('title');
        });
        $userId = $this->connection->table('users')->insertGetId(['name' => 'Ada', 'active' => 1]);
        $this->connection->table('profiles')->insert([
            'user_id' => $userId,
            'title' => 'Engineer',
        ]);

        $row = $this->connection->table('users')
            ->select('users.id')
            ->selectAs('users.name', 'user_name')
            ->selectAs('profiles.title', 'profile_title')
            ->join('profiles', 'users.id', '=', 'profiles.user_id')
            ->where('users.id', $userId)
            ->first();

        self::assertSame('Ada', $row['user_name']);
        self::assertSame('Engineer', $row['profile_title']);
        self::assertSame(1, $this->connection->table('users')->where('id', $userId)->update(['active' => 0]));
        self::assertSame(1, $this->connection->table('profiles')->where('user_id', $userId)->delete());
        self::assertSame(0, $this->connection->table('profiles')->count());
    }

    public function testItBlocksUnboundedWritesAndUnsafeIdentifiers(): void
    {
        $this->expectException(LogicException::class);
        $this->connection->table('users')->update(['active' => 0]);
    }

    public function testItRollsBackTransactionsAndNestedSavepoints(): void
    {
        try {
            $this->connection->transaction(function (ConnectionInterface $connection): void {
                $connection->table('users')->insert(['name' => 'outer', 'active' => 1]);
                try {
                    $connection->transaction(function (ConnectionInterface $nested): void {
                        $nested->table('users')->insert(['name' => 'nested', 'active' => 1]);
                        throw new RuntimeException('rollback nested savepoint');
                    });
                } catch (RuntimeException $exception) {
                    self::assertSame('rollback nested savepoint', $exception->getMessage());
                }
                $connection->table('users')->insert(['name' => 'after', 'active' => 1]);
            });
        } catch (RuntimeException $exception) {
            self::fail($exception->getMessage());
        }

        self::assertSame(2, $this->connection->table('users')->count());
        self::assertSame(0, $this->connection->table('users')->where('name', 'nested')->count());
    }

    public function testDialectIdentifiersAndPaginationSqlAreQuoted(): void
    {
        $mysql = new Connection(new PDO('sqlite::memory:'), new MySqlDriver());
        $postgres = new Connection(new PDO('sqlite::memory:'), new PostgreSqlDriver());
        $mysqlQuery = (new QueryBuilder($mysql, 'users'))
            ->where('users.name', "O'Reilly")
            ->orderBy('users.id', 'DESC')
            ->limit(5)
            ->offset(10);
        $postgresQuery = (new QueryBuilder($postgres, 'users'))
            ->where('name', 'Ada')
            ->limit(5);

        self::assertSame(
            'SELECT * FROM `users` WHERE `users`.`name` = :where_0 ORDER BY `users`.`id` DESC LIMIT 5 OFFSET 10',
            $mysqlQuery->toSql()
        );
        self::assertSame([':where_0' => "O'Reilly"], $mysqlQuery->bindings());
        self::assertSame(
            'SELECT * FROM "users" WHERE "name" = :where_0 LIMIT 5',
            $postgresQuery->toSql()
        );
    }

    public function testPostgreSqlGeneratedIdsUseReturning(): void
    {
        $postgresDialect = new Connection(new PDO('sqlite::memory:'), new PostgreSqlDriver());
        $postgresDialect->execute('CREATE TABLE "identities" ("id" INTEGER PRIMARY KEY AUTOINCREMENT, "name" TEXT)');

        self::assertSame('1', $postgresDialect->table('identities')->insertGetId(['name' => 'Ada']));
    }

    public function testDatabaseProviderRegistersConfiguredConnections(): void
    {
        $application = new \Earjon\Application\Application();
        $application->register(new DatabaseServiceProvider(
            ['testing' => ['driver' => 'sqlite', 'database' => ':memory:']],
            'testing'
        ));
        $application->boot();
        $manager = $application->container()->get(ConnectionManager::class);

        self::assertInstanceOf(ConnectionManager::class, $manager);
        self::assertSame($manager->connection(), $manager->connection());
    }

    public function testItRejectsUnsafeIdentifiersAndConnectionDsnValues(): void
    {
        try {
            $this->connection->table('users; DROP TABLE users');
            self::fail('Unsafe identifiers must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $manager = new ConnectionManager([
            'mysql' => [
                'driver' => 'mysql',
                'database' => 'db;host=attacker',
            ],
        ]);
        $this->expectException(InvalidArgumentException::class);
        $manager->connection('mysql');
    }
}
