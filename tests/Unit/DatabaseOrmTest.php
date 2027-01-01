<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\ConnectionManager;
use Earjon\Database\ORM\Model;
use Earjon\Database\Schema\SchemaBuilder;
use Earjon\Database\ORM\ModelQuery;
use Earjon\Database\QueryProfiler;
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
        $schema->createTable('roles', static function ($table): void {
            $table->id();
            $table->string('name');
        });
        $schema->createTable('user_roles', static function ($table): void {
            $table->integer('user_id');
            $table->integer('role_id');
            $table->primaryKey('user_id', 'role_id');
        });
        $schema->createTable('profiles', static function ($table): void {
            $table->id();
            $table->integer('user_id');
            $table->string('title');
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

    public function testItCastsAttributesAndUsesAccessorsAndMutators(): void
    {
        $user = new DatabaseTestUser($this->connection, ['name' => '  Ada  ', 'group_id' => null]);
        $user->save();

        self::assertSame('Ada', $user->get('name'));
        self::assertSame((int) $user->get('id'), $user->get('id'));
        self::assertSame('Ada', $user->get('name_raw'));
    }

    public function testItSupportsLocalScopesGlobalScopesAndObservers(): void
    {
        (new DatabaseTestUser($this->connection, ['name' => 'Ada', 'group_id' => null]))->save();
        (new DatabaseTestUser($this->connection, ['name' => 'Grace', 'group_id' => null]))->save();
        (new DatabaseTestUser($this->connection, ['name' => 'Hidden', 'group_id' => null]))->save();

        self::assertSame(2, DatabaseScopedUser::query($this->connection)->scope('named', 'a')->count());
        self::assertSame(
            2,
            DatabaseScopedUser::query($this->connection)->count(),
            'The global scope should exclude the Hidden model.'
        );

        $created = [];
        DatabaseScopedUser::observe(static function (string $event, Model $model) use (&$created): void {
            if ($event === 'created') {
                $created[] = $model->get('name');
            }
        });
        (new DatabaseScopedUser($this->connection, ['name' => 'Katherine']))->save();
        self::assertSame(['Katherine'], $created);
    }

    public function testItEagerLoadsRelationsAndSupportsOneToManyContracts(): void
    {
        $group = new DatabaseTestGroup($this->connection, ['name' => 'admins']);
        $group->save();
        $user = new DatabaseTestUser($this->connection, ['name' => 'Ada', 'group_id' => $group->get('id')]);
        $user->save();

        $found = DatabaseTestGroup::query($this->connection)->with('users')->find($group->get('id'));
        self::assertInstanceOf(DatabaseTestGroup::class, $found);
        self::assertCount(1, $found->relation('users'));

        $profile = new DatabaseTestProfile($this->connection, ['user_id' => $user->get('id'), 'title' => 'Engineer']);
        $profile->save();
        self::assertInstanceOf(DatabaseTestProfile::class, $user->hasOne(DatabaseTestProfile::class, 'user_id'));
    }

    public function testItSupportsManyToManyRelationships(): void
    {
        $user = new DatabaseTestUser($this->connection, ['name' => 'Ada']);
        $user->save();
        $role = new DatabaseTestRole($this->connection, ['name' => 'admin']);
        $role->save();
        $this->connection->table('user_roles')->insert([
            'user_id' => $user->get('id'),
            'role_id' => $role->get('id'),
        ]);

        $roles = $user->belongsToMany(
            DatabaseTestRole::class,
            'user_roles',
            'user_id',
            'role_id'
        )->get();

        self::assertCount(1, $roles);
        self::assertSame('admin', $roles[0]->get('name'));
    }

    public function testItProfilesSlowAndRepeatedQueries(): void
    {
        $this->connection->setSlowQueryThreshold(0);
        $profiler = new QueryProfiler($this->connection);

        DatabaseTestUser::query($this->connection)->count();
        DatabaseTestUser::query($this->connection)->count();

        self::assertCount(2, $profiler->queries());
        self::assertCount(2, $profiler->slowQueries());
        self::assertNotEmpty($profiler->potentialNPlusOneQueries());
    }
}

final class DatabaseTestGroup extends Model
{
    protected static ?string $table = 'groups';
    protected static array $fillable = ['name'];

    public function users(): ModelQuery
    {
        return $this->hasMany(DatabaseTestUser::class, 'group_id');
    }
}

final class DatabaseTestUser extends Model
{
    protected static ?string $table = 'users';
    protected static array $fillable = ['name', 'group_id'];
    protected static bool $timestamps = true;
    protected static bool $softDeletes = true;
    protected static array $casts = ['id' => 'int'];

    protected function setNameAttribute(mixed $value): mixed
    {
        return is_string($value) ? trim($value) : $value;
    }

    protected function getNameRawAttribute(mixed $value): mixed
    {
        return $this->attributes['name'] ?? null;
    }
}

final class DatabaseTestRole extends Model
{
    protected static ?string $table = 'roles';
    protected static array $fillable = ['name'];
}

final class DatabaseTestProfile extends Model
{
    protected static ?string $table = 'profiles';
    protected static array $fillable = ['user_id', 'title'];
}

final class DatabaseScopedUser extends Model
{
    protected static ?string $table = 'users';
    protected static array $fillable = ['name', 'group_id'];

    public static function applyGlobalScopes(ModelQuery $query): void
    {
        $query->where('name', '!=', 'Hidden');
    }

    public static function scopeNamed(ModelQuery $query, string $prefix): ModelQuery
    {
        return $query->where('name', 'LIKE', '%' . $prefix . '%');
    }
}
