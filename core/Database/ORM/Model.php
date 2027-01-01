<?php

declare(strict_types=1);

namespace Earjon\Database\ORM;

use Earjon\Database\ConnectionInterface;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;

abstract class Model
{
    protected static ?string $table = null;
    protected static string $primaryKey = 'id';
    protected static array $fillable = [];
    protected static bool $timestamps = false;
    protected static bool $softDeletes = false;
    /** @var array<string, string> */
    protected static array $casts = [];
    /** @var list<callable|object> */
    protected static array $observers = [];

    /** @var array<string, mixed> */
    private array $relations = [];

    /** @param array<string, mixed> $attributes */
    final public function __construct(
        protected readonly ConnectionInterface $connection,
        array $attributes = []
    ) {
        $this->fill($attributes);
    }

    /** @var array<string, mixed> */
    protected array $attributes = [];

    private bool $exists = false;

    public static function tableName(): string
    {
        if (static::$table !== null) {
            return static::$table;
        }

        $shortName = (new ReflectionClass(static::class))->getShortName();
        $snakeName = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $shortName) ?? $shortName);

        return $snakeName . 's';
    }

    public static function primaryKeyName(): string
    {
        return static::$primaryKey;
    }

    public static function usesSoftDeletes(): bool
    {
        return static::$softDeletes;
    }

    public static function query(ConnectionInterface $connection): ModelQuery
    {
        return new ModelQuery(static::class, $connection);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return static
     */
    public static function hydrate(ConnectionInterface $connection, array $attributes): static
    {
        $model = new static($connection);
        $model->attributes = $attributes;
        $model->exists = true;

        return $model;
    }

    /** @param array<string, mixed> $attributes */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $name => $value) {
            if (!is_string($name) || !in_array($name, static::$fillable, true)) {
                throw new InvalidArgumentException(sprintf('Attribute "%s" is not mass assignable.', (string) $name));
            }
            $this->set($name, $value);
        }

        return $this;
    }

    public function set(string $name, mixed $value): static
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Model attribute "%s" is invalid.', $name));
        }
        $mutator = 'set' . str_replace(' ', '', ucwords(str_replace('_', ' ', $name))) . 'Attribute';
        if (method_exists($this, $mutator)) {
            $value = $this->{$mutator}($value);
        }
        $this->attributes[$name] = $value;

        return $this;
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $accessor = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $name))) . 'Attribute';
        if (method_exists($this, $accessor)) {
            $value = array_key_exists($name, $this->attributes) ? $this->attributes[$name] : $default;
            return $this->{$accessor}($value);
        }
        if (!array_key_exists($name, $this->attributes)) {
            return $default;
        }
        if ($this->attributes[$name] === null) {
            return null;
        }

        $value = $this->attributes[$name];
        $cast = static::$casts[$name] ?? null;

        return match ($cast) {
            'int', 'integer' => (int) $value,
            'float', 'double', 'real' => (float) $value,
            'bool', 'boolean' => filter_var($value, FILTER_VALIDATE_BOOL),
            'string' => (string) $value,
            'array', 'json' => is_string($value)
                ? json_decode($value, true)
                : (is_array($value) ? $value : []),
            'object' => is_string($value)
                ? json_decode($value)
                : (is_object($value) ? $value : (object) $value),
            'datetime', 'date' => $value instanceof \DateTimeInterface
                ? $value
                : new \DateTimeImmutable((string) $value),
            default => $value,
        };
    }

    /** @return array<string, mixed> */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function save(): bool
    {
        $primaryKey = static::primaryKeyName();
        $this->dispatchModelEvent($this->exists ? 'updating' : 'creating');
        if (static::$timestamps) {
            $now = gmdate('Y-m-d H:i:s');
            if ($this->exists) {
                $this->attributes['updated_at'] = $now;
            } else {
                $this->attributes['created_at'] ??= $now;
                $this->attributes['updated_at'] ??= $now;
            }
        }

        $query = $this->connection->table(static::tableName());
        if ($this->exists) {
            $id = $this->attributes[$primaryKey] ?? null;
            if ($id === null) {
                throw new LogicException(sprintf('Existing model has no primary key "%s".', $primaryKey));
            }

            $values = $this->attributes;
            unset($values[$primaryKey]);
            if ($values !== []) {
                $query->where($primaryKey, $id)->update($values);
            }
            $this->dispatchModelEvent('updated');

            return true;
        }

        if (array_key_exists($primaryKey, $this->attributes)) {
            $query->insert($this->attributes);
        } else {
            $this->attributes[$primaryKey] = $query->insertGetId($this->attributes, $primaryKey);
        }
        $this->exists = true;
        $this->dispatchModelEvent('created');

        return true;
    }

    public function delete(): bool
    {
        if (!$this->exists) {
            return false;
        }
        $this->dispatchModelEvent('deleting');

        $primaryKey = static::primaryKeyName();
        $id = $this->attributes[$primaryKey] ?? null;
        if ($id === null) {
            throw new LogicException(sprintf('Existing model has no primary key "%s".', $primaryKey));
        }

        if (static::$softDeletes) {
            $this->attributes['deleted_at'] = gmdate('Y-m-d H:i:s');
            $this->connection->table(static::tableName())
                ->where($primaryKey, $id)
                ->update(['deleted_at' => $this->attributes['deleted_at']]);
            $this->dispatchModelEvent('deleted');

            return true;
        }

        $this->connection->table(static::tableName())->where($primaryKey, $id)->delete();
        $this->exists = false;
        $this->dispatchModelEvent('deleted');

        return true;
    }

    public function restore(): bool
    {
        if (!static::$softDeletes) {
            throw new LogicException('This model does not use soft deletes.');
        }
        if (!$this->exists) {
            return false;
        }

        $primaryKey = static::primaryKeyName();
        $id = $this->attributes[$primaryKey] ?? null;
        if ($id === null) {
            throw new LogicException(sprintf('Existing model has no primary key "%s".', $primaryKey));
        }

        $this->connection->table(static::tableName())
            ->where($primaryKey, $id)
            ->update(['deleted_at' => null]);
        $this->attributes['deleted_at'] = null;
        $this->dispatchModelEvent('restored');

        return true;
    }

    public function refresh(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $primaryKey = static::primaryKeyName();
        $id = $this->attributes[$primaryKey] ?? null;
        if ($id === null) {
            throw new LogicException(sprintf('Existing model has no primary key "%s".', $primaryKey));
        }

        $query = static::query($this->connection)->withTrashed()->where($primaryKey, $id);
        $fresh = $query->first();
        if ($fresh === null) {
            return false;
        }
        $this->attributes = $fresh->attributes();

        return true;
    }

    public function hasMany(string $relatedModel, string $foreignKey, ?string $localKey = null): ModelQuery
    {
        $this->assertRelatedModel($relatedModel);
        $value = $this->get($localKey ?? static::primaryKeyName());
        $query = $relatedModel::query($this->connection);

        return $value === null ? $query->whereIn($foreignKey, []) : $query->where($foreignKey, $value);
    }

    public function belongsTo(string $relatedModel, string $foreignKey, ?string $ownerKey = null): ?Model
    {
        $this->assertRelatedModel($relatedModel);
        $value = $this->get($foreignKey);
        if ($value === null) {
            return null;
        }

        return $relatedModel::query($this->connection)
            ->where($ownerKey ?? $relatedModel::primaryKeyName(), $value)
            ->first();
    }

    public function hasOne(string $relatedModel, string $foreignKey, ?string $localKey = null): ?Model
    {
        $this->assertRelatedModel($relatedModel);
        $value = $this->get($localKey ?? static::primaryKeyName());
        if ($value === null) {
            return null;
        }

        return $relatedModel::query($this->connection)->where($foreignKey, $value)->first();
    }

    public function belongsToMany(
        string $relatedModel,
        string $pivotTable,
        string $foreignPivotKey,
        string $relatedPivotKey,
        ?string $relatedKey = null,
        ?string $localKey = null
    ): ModelQuery {
        $this->assertRelatedModel($relatedModel);
        $value = $this->get($localKey ?? static::primaryKeyName());
        $query = $relatedModel::query($this->connection)
            ->select($relatedModel::tableName() . '.*')
            ->join(
                $pivotTable,
                $relatedModel::tableName() . '.' . ($relatedKey ?? $relatedModel::primaryKeyName()),
                '=',
                $pivotTable . '.' . $relatedPivotKey
            );

        return $value === null
            ? $query->whereIn($pivotTable . '.' . $foreignPivotKey, [])
            : $query->where($pivotTable . '.' . $foreignPivotKey, $value);
    }

    public function setRelation(string $name, mixed $value): static
    {
        $this->relations[$name] = $value;

        return $this;
    }

    public function relation(string $name, mixed $default = null): mixed
    {
        return $this->relations[$name] ?? $default;
    }

    public function hasRelation(string $name): bool
    {
        return array_key_exists($name, $this->relations);
    }

    /** @param callable|object $observer */
    public static function observe(callable|object $observer): void
    {
        static::$observers[] = $observer;
    }

    public static function applyGlobalScopes(ModelQuery $query): void
    {
    }

    /** @param callable|object $observer */
    private function dispatchModelEvent(string $event): void
    {
        foreach (static::$observers as $observer) {
            if (is_callable($observer)) {
                $observer($event, $this);
                continue;
            }
            if (method_exists($observer, $event)) {
                $observer->{$event}($this);
            }
        }
    }

    private function assertRelatedModel(string $relatedModel): void
    {
        if (!is_subclass_of($relatedModel, self::class)) {
            throw new InvalidArgumentException(sprintf('Related class "%s" must extend %s.', $relatedModel, self::class));
        }
    }
}
