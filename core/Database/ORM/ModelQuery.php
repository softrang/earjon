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

    /** @param class-string<Model> $modelClass */
    public function __construct(
        private readonly string $modelClass,
        private readonly ConnectionInterface $connection
    ) {
        if (!is_subclass_of($modelClass, Model::class)) {
            throw new InvalidArgumentException(sprintf('Class "%s" must extend %s.', $modelClass, Model::class));
        }
        $this->query = $connection->table($modelClass::tableName());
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

        return array_map(
            fn (array $row): Model => $this->modelClass::hydrate($this->connection, $row),
            $rows
        );
    }

    public function first(): ?Model
    {
        $row = $this->queryWithDeleteScope()->first();

        return $row === null ? null : $this->modelClass::hydrate($this->connection, $row);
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

        return new Paginator($items, $paginator->total(), $page, $perPage);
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
