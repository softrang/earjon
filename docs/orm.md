# ORM

EARJON models extend `Earjon\Database\ORM\Model` and use the configured PDO connection.

```php
use Earjon\Database\ORM\Model;
use Earjon\Database\ORM\ModelQuery;

final class User extends Model
{
    protected static ?string $table = 'users';
    protected static array $fillable = ['name', 'group_id'];
    protected static bool $timestamps = true;
    protected static bool $softDeletes = true;
    protected static array $casts = ['active' => 'boolean'];
}
```

## Attribute casting and accessors

Supported casts include `int`, `integer`, `float`, `double`, `bool`, `boolean`, `string`, `array`, `json`, `object`, `date`, and `datetime`.

Define accessor and mutator methods using attribute names:

```php
protected function getDisplayNameAttribute(mixed $value): mixed
{
    return strtoupper((string) $value);
}

protected function setDisplayNameAttribute(mixed $value): mixed
{
    return trim((string) $value);
}
```

## Local and global scopes

```php
public static function scopeActive(ModelQuery $query): ModelQuery
{
    return $query->where('active', true);
}

$users = User::query($connection)->scope('active')->get();
```

Override `applyGlobalScopes()` on a model to add constraints to every model query.

## Relationships

The model supports `hasMany`, `belongsTo`, `hasOne`, and `belongsToMany`.

```php
public function posts(): ModelQuery
{
    return $this->hasMany(Post::class, 'user_id');
}

$users = User::query($connection)->with('posts')->get();
```

Each eager-loaded relation is stored on the model and available through `relation()`:

```php
$posts = $user->relation('posts');
```

## Model events and observers

```php
User::observe(new UserObserver());
```

Observers receive lifecycle methods for `creating`, `updating`, `created`, `updated`, `deleting`, `deleted`, and `restored`. Closures may also be registered and receive `(eventName, model)`.
