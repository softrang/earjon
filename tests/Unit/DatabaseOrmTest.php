<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\ConnectionManager;
use Earjon\Database\ORM\Model;
use Earjon\Database\Schema\SchemaBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DatabaseOrmTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        $this->connection = (new ConnectionManager(
            ['testing' => ['driver' => 'sqlite', 'database' => ':memory:']],
            'testing'
        ))->connection();

        $schema = new SchemaBuilder($this->connection);
        $schema->createTable('groups', static function ($table): void {
            $table->id();
            $table->string('name');
        });
        $schema->createTable('users', static function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('group_id', true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function testItPersistsModelsAndResolvesRelationships(): void
    {
        $group = new DatabaseTestGroup($this->connection, ['name' => 'admins']);
        $group->save();
        $user = new DatabaseTestUser($this->connection, ['name' => 'Ada', 'group_id' => $group->get('id')]);
        $user->save();

        $found = DatabaseTestUser::query($this->connection)->find($user->get('id'));

        self::assertInstanceOf(DatabaseTestUser::class, $found);
        self::assertSame('Ada', $found->get('name'));
        self::assertTrue($found->exists());
        self::assertInstanceOf(DatabaseTestGroup::class, $found->belongsTo(DatabaseTestGroup::class, 'group_id'));
        self::assertCount(1, $group->hasMany(DatabaseTestUser::class, 'group_id')->get());
        self::assertNotNull($user->get('created_at'));

        $found->set('name', 'Ada Lovelace')->save();
        $found->refresh();
        self::assertSame('Ada Lovelace', $found->get('name'));
    }

    public function testItAppliesSoftDeleteScopesAndCanRestoreModels(): void
    {
        $user = new DatabaseTestUser($this->connection, ['name' => 'Grace']);
        $user->save();
        $user->delete();

        self::assertSame(0, DatabaseTestUser::query($this->connection)->count());
        self::assertSame(1, DatabaseTestUser::query($this->connection)->withTrashed()->count());
        self::assertSame(1, DatabaseTestUser::query($this->connection)->onlyTrashed()->count());

        $deleted = DatabaseTestUser::query($this->connection)->onlyTrashed()->first();
        self::assertInstanceOf(DatabaseTestUser::class, $deleted);
        self::assertTrue($deleted->restore());
        self::assertSame(1, DatabaseTestUser::query($this->connection)->count());
    }

    public function testItEnforcesFillableAttributesAndPaginatesModels(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatabaseTestUser($this->connection, ['id' => 10]);
    }

    public function testModelPaginatorHydratesItems(): void
    {
        foreach (['Ada', 'Grace', 'Katherine'] as $name) {
            (new DatabaseTestUser($this->connection, ['name' => $name]))->save();
        }

        $paginator = DatabaseTestUser::query($this->connection)->orderBy('id')->paginate(2, 1);

        self::assertSame(3, $paginator->total());
        self::assertInstanceOf(DatabaseTestUser::class, $paginator->items()[0]);
        self::assertSame('Grace', $paginator->items()[0]->get('name'));
    }
}

final class DatabaseTestGroup extends Model
{
    protected static ?string $table = 'groups';
    protected static array $fillable = ['name'];
}

final class DatabaseTestUser extends Model
{
    protected static ?string $table = 'users';
    protected static array $fillable = ['name', 'group_id'];
    protected static bool $timestamps = true;
    protected static bool $softDeletes = true;
}
