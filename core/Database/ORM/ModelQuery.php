<?php

declare(strict_types=1);

namespace Earjon\Database\ORM;

use Earjon\Database\ConnectionInterface;
use Earjon\Database\Query\Paginator;
use Earjon\Database\Query\QueryBuilder;
use InvalidArgumentException;

final class ModelQuery
{
    private QueryBuilder $query;
    private bool $withTrashed = false;
    private bool $onlyTrashed = false;
    /** @var list<string> */
    private array $eagerRelations = [];

    /** @param class-string<Model> $modelClass */
    public function __construct(
        private readonly string $modelClass,
        private readonly ConnectionInterface $connection
    ) {
        if (!is_subclass_of($modelClass, Model::class)) {
            throw new InvalidArgumentException(sprintf('Class "%s" must extend %s.', $modelClass, Model::class));
        }
        $this->query = $connection->table($modelClass::tableName());
        $modelClass::applyGlobalScopes($this);
    }

    public function select(string ...$columns): self
    {
        $this->query->select(...$columns);

        return $this;
    }

    public function join(
        string $table,
        string $first,
        string $operator,
        string $second,
        string $type = 'INNER'
    ): self {
        $this->query->join($table, $first, $operator, $second, $type);

        return $this;
    }

    public function scope(string $name, mixed ...$arguments): self
    {
        $method = 'scope' . str_replace(' ', '', ucwords(str_replace('_', ' ', $name)));
        if (!method_exists($this->modelClass, $method)) {
            throw new InvalidArgumentException(sprintf('Unknown local scope "%s".', $name));
        }
        $result = $this->modelClass::$method($this, ...$arguments);
        if ($result instanceof self) {
            return $result;
        }
        if ($result !== null) {
            throw new InvalidArgumentException(sprintf('Local scope "%s" must return the model query.', $name));
        }

        return $this;
    }

    /** @param string|list<string> $relations */
    public function with(string|array $relations): self
    {
        $relations = is_string($relations) ? [$relations] : $relations;
        foreach ($relations as $relation) {
            if (!is_string($relation) || $relation === '') {
                throw new InvalidArgumentException('Eager relation names must be non-empty strings.');
            }
            if (!in_array($relation, $this->eagerRelations, true)) {
                $this->eagerRelations[] = $relation;
            }
        }

        return $this;
    }

    public function where(string $column, mixed ...$arguments): self
    {
        $this->query->where($column, ...$arguments);

        return $this;
    }

    public function orWhere(string $column, mixed ...$arguments): self
    {
        $this->query->orWhere($column, ...$arguments);

        return $this;
    }

    public function whereIn(string $column, array $values): self
    {
        $this->query->whereIn($column, $values);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $this->query->orderBy($column, $direction);

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->query->limit($limit);

        return $this;
    }

    public function withTrashed(): self
    {
        $this->withTrashed = true;
        $this->onlyTrashed = false;

        return $this;
    }

    public function onlyTrashed(): self
    {
        $this->withTrashed = true;
        $this->onlyTrashed = true;

        return $this;
    }

    /** @return list<Model> */
    public function get(): array
    {
        $rows = $this->queryWithDeleteScope()->get();

        $models = array_map(
            fn (array $row): Model => $this->modelClass::hydrate($this->connection, $row),
            $rows
        );
        $this->eagerLoad($models);

        return $models;
    }

    public function first(): ?Model
    {
        $row = $this->queryWithDeleteScope()->first();

        if ($row === null) {
            return null;
        }
        $model = $this->modelClass::hydrate($this->connection, $row);
        $this->eagerLoad([$model]);

        return $model;
    }

    public function find(mixed $id): ?Model
    {
        return $this->where($this->modelClass::primaryKeyName(), $id)->first();
    }

    public function count(): int
    {
        return $this->queryWithDeleteScope()->count();
    }

    public function paginate(int $page = 1, int $perPage = 15): Paginator
    {
        $paginator = $this->queryWithDeleteScope()->paginate($page, $perPage);
        $items = array_map(
            fn (array $row): Model => $this->modelClass::hydrate($this->connection, $row),
            $paginator->items()
        );
        $this->eagerLoad($items);

        return new Paginator($items, $paginator->total(), $page, $perPage);
    }

    /** @param list<Model> $models */
    private function eagerLoad(array $models): void
    {
        if ($models === [] || $this->eagerRelations === []) {
            return;
        }
        foreach ($models as $model) {
            foreach ($this->eagerRelations as $relation) {
                if (!method_exists($model, $relation)) {
                    throw new InvalidArgumentException(sprintf(
                        'Eager relation "%s" does not exist on "%s".',
                        $relation,
                        $model::class
                    ));
                }
                $value = $model->{$relation}();
                if ($value instanceof self) {
                    $value = $value->get();
                }
                $model->setRelation($relation, $value);
            }
        }
    }

    private function queryWithDeleteScope(): QueryBuilder
    {
        $query = clone $this->query;
        if ($this->modelClass::usesSoftDeletes()) {
            if ($this->onlyTrashed) {
                $query->whereNotNull('deleted_at');
            } elseif (!$this->withTrashed) {
                $query->whereNull('deleted_at');
            }
        }

        return $query;
    }
}
