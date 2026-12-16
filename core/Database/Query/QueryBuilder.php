<?php

declare(strict_types=1);

namespace Earjon\Database\Query;

use DateTimeInterface;
use Earjon\Database\ConnectionInterface;
use InvalidArgumentException;
use LogicException;

final class QueryBuilder
{
    private const OPERATORS = ['=', '!=', '<>', '>', '<', '>=', '<=', 'LIKE', 'NOT LIKE'];

    /** @var list<array{column: string, alias: ?string}> */
    private array $columns = [];

    /** @var list<array{type: string, table: string, first: string, operator: string, second: string}> */
    private array $joins = [];

    /** @var list<array<string, mixed>> */
    private array $wheres = [];

    /** @var list<array{column: string, direction: string}> */
    private array $orders = [];

    private ?int $limitValue = null;
    private int $offsetValue = 0;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly string $table
    ) {
        $this->connection->driver()->quoteIdentifier($table);
    }

    public function select(string ...$columns): self
    {
        $columns = $columns === [] ? ['*'] : $columns;
        $this->columns = [];

        foreach ($columns as $column) {
            $this->connection->driver()->quoteColumn($column);
            $this->columns[] = ['column' => $column, 'alias' => null];
        }

        return $this;
    }

    public function selectAs(string $column, string $alias): self
    {
        if ($column === '*' || str_ends_with($column, '.*')) {
            throw new InvalidArgumentException('Wildcard columns cannot be assigned an alias.');
        }
        $this->connection->driver()->quoteColumn($column);
        $this->connection->driver()->quoteSimpleIdentifier($alias);
        $this->columns[] = ['column' => $column, 'alias' => $alias];

        return $this;
    }

    public function join(
        string $table,
        string $first,
        string $operator,
        string $second,
        string $type = 'INNER'
    ): self {
        $type = strtoupper($type);
        if (!in_array($type, ['INNER', 'LEFT', 'RIGHT'], true)) {
            throw new InvalidArgumentException('Join type must be INNER, LEFT, or RIGHT.');
        }

        $this->connection->driver()->quoteIdentifier($table);
        $this->connection->driver()->quoteColumn($first);
        $this->connection->driver()->quoteColumn($second);
        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'first' => $first,
            'operator' => $this->normalizeOperator($operator),
            'second' => $second,
        ];

        return $this;
    }

    public function where(string $column, mixed ...$arguments): self
    {
        return $this->addWhere($column, $arguments, 'AND');
    }

    public function orWhere(string $column, mixed ...$arguments): self
    {
        return $this->addWhere($column, $arguments, 'OR');
    }

    public function whereNull(string $column): self
    {
        return $this->addNullWhere($column, false, 'AND');
    }

    public function whereNotNull(string $column): self
    {
        return $this->addNullWhere($column, true, 'AND');
    }

    public function whereIn(string $column, array $values): self
    {
        return $this->addInWhere($column, $values, false, 'AND');
    }

    public function whereNotIn(string $column, array $values): self
    {
        return $this->addInWhere($column, $values, true, 'AND');
    }

    public function orWhereIn(string $column, array $values): self
    {
        return $this->addInWhere($column, $values, false, 'OR');
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $this->connection->driver()->quoteColumn($column);
        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Order direction must be ASC or DESC.');
        }
        $this->orders[] = ['column' => $column, 'direction' => $direction];

        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('Query limits cannot be negative.');
        }
        $this->limitValue = $limit;

        return $this;
    }

    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new InvalidArgumentException('Query offsets cannot be negative.');
        }
        $this->offsetValue = $offset;

        return $this;
    }

    /** @return list<array<string, mixed>> */
    public function get(): array
    {
        [$sql, $bindings] = $this->compileSelect();

        return $this->connection->select($sql, $bindings);
    }

    /** @return array<string, mixed>|null */
    public function first(): ?array
    {
        $query = clone $this;
        $query->limit(1);

        return $query->get()[0] ?? null;
    }

    public function value(string $column): mixed
    {
        $query = clone $this;
        $query->select($column);
        $row = $query->first();

        return $row === null ? null : reset($row);
    }

    public function count(): int
    {
        $bindings = [];
        $index = 0;
        $sql = 'SELECT COUNT(*) AS aggregate FROM '
            . $this->connection->driver()->quoteIdentifier($this->table)
            . $this->compileJoins()
            . $this->compileWheres($bindings, $index);
        $row = $this->connection->select($sql, $bindings)[0] ?? null;

        return $row === null ? 0 : (int) $row['aggregate'];
    }

    public function insert(array $values): int
    {
        [$sql, $bindings] = $this->compileInsert($values);

        return $this->connection->execute($sql, $bindings);
    }

    public function insertGetId(array $values, string $column = 'id'): string
    {
        if ($this->connection->driver()->name() === 'pgsql') {
            [$sql, $bindings] = $this->compileInsert($values);
            $sql .= ' RETURNING ' . $this->connection->driver()->quoteSimpleIdentifier($column);
            $row = $this->connection->select($sql, $bindings)[0] ?? null;
            if ($row === null || !isset($row[$column])) {
                throw new LogicException(sprintf('The PostgreSQL insert did not return "%s".', $column));
            }

            return (string) $row[$column];
        }

        $this->insert($values);
        $id = $this->connection->lastInsertId();
        if ($id === false || $id === '') {
            throw new LogicException('The database driver did not return an inserted identifier.');
        }

        return $id;
    }

    public function update(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Update values must not be empty.');
        }
        if ($this->wheres === []) {
            throw new LogicException('Refusing to update every row without an explicit where clause.');
        }

        $sets = [];
        $bindings = [];
        foreach ($values as $column => $value) {
            if (!is_string($column)) {
                throw new InvalidArgumentException('Update column names must be strings.');
            }
            $placeholder = ':set_' . count($bindings);
            $sets[] = $this->connection->driver()->quoteSimpleIdentifier($column) . ' = ' . $placeholder;
            $bindings[$placeholder] = $this->normalizeBinding($value);
        }

        $index = 0;
        $whereSql = $this->compileWheres($bindings, $index);
        $sql = 'UPDATE ' . $this->connection->driver()->quoteIdentifier($this->table)
            . ' SET ' . implode(', ', $sets) . $whereSql;

        return $this->connection->execute($sql, $bindings);
    }

    public function delete(): int
    {
        if ($this->wheres === []) {
            throw new LogicException('Refusing to delete every row without an explicit where clause.');
        }

        $bindings = [];
        $index = 0;
        $whereSql = $this->compileWheres($bindings, $index);
        $sql = 'DELETE FROM ' . $this->connection->driver()->quoteIdentifier($this->table) . $whereSql;

        return $this->connection->execute($sql, $bindings);
    }

    public function paginate(int $page = 1, int $perPage = 15): Paginator
    {
        if ($page < 1 || $perPage < 1 || $page - 1 > intdiv(PHP_INT_MAX, $perPage)) {
            throw new InvalidArgumentException('Pagination page and page size must be positive and within range.');
        }

        $total = $this->count();
        $query = clone $this;
        $query->limit($perPage)->offset(($page - 1) * $perPage);

        return new Paginator($query->get(), $total, $page, $perPage);
    }

    /** @return array<string, mixed> */
    public function bindings(): array
    {
        [, $bindings] = $this->compileSelect();

        return $bindings;
    }

    public function toSql(): string
    {
        [$sql] = $this->compileSelect();

        return $sql;
    }

    /**
     * @param list<mixed> $arguments
     */
    private function addWhere(string $column, array $arguments, string $boolean): self
    {
        $this->connection->driver()->quoteColumn($column);
        if (count($arguments) === 1) {
            $operator = '=';
            $value = $arguments[0];
        } elseif (count($arguments) === 2) {
            $operator = $this->normalizeOperator((string) $arguments[0]);
            $value = $arguments[1];
        } else {
            throw new InvalidArgumentException('where() expects a value or an operator and a value.');
        }

        if ($value === null && in_array($operator, ['=', '!=', '<>'], true)) {
            return $this->addNullWhere($column, $operator !== '=', $boolean);
        }

        $this->wheres[] = [
            'type' => 'basic',
            'column' => $column,
            'operator' => $operator,
            'value' => $this->normalizeBinding($value),
            'boolean' => $boolean,
        ];

        return $this;
    }

    private function addNullWhere(string $column, bool $not, string $boolean): self
    {
        $this->connection->driver()->quoteColumn($column);
        $this->wheres[] = [
            'type' => 'null',
            'column' => $column,
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /** @param list<mixed> $values */
    private function addInWhere(string $column, array $values, bool $not, string $boolean): self
    {
        $this->connection->driver()->quoteColumn($column);
        $this->wheres[] = [
            'type' => 'in',
            'column' => $column,
            'values' => array_map($this->normalizeBinding(...), $values),
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    private function normalizeOperator(string $operator): string
    {
        $operator = strtoupper(trim($operator));
        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported SQL operator "%s".', $operator));
        }

        return $operator;
    }

    private function normalizeBinding(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s.uP');
        }
        if (is_array($value) || is_object($value) || is_resource($value)) {
            throw new InvalidArgumentException('Query values must be scalar, null, or DateTimeInterface values.');
        }

        return $value;
    }

    /** @param array<string, mixed> $values
     *  @return array{string, array<string, mixed>}
     */
    private function compileInsert(array $values): array
    {
        if ($values === [] || array_is_list($values)) {
            throw new InvalidArgumentException('Insert values must be a non-empty associative array.');
        }

        $columns = [];
        $placeholders = [];
        $bindings = [];
        foreach ($values as $column => $value) {
            if (!is_string($column)) {
                throw new InvalidArgumentException('Insert column names must be strings.');
            }
            $columns[] = $this->connection->driver()->quoteSimpleIdentifier($column);
            $placeholder = ':insert_' . count($bindings);
            $placeholders[] = $placeholder;
            $bindings[$placeholder] = $this->normalizeBinding($value);
        }

        $sql = 'INSERT INTO ' . $this->connection->driver()->quoteIdentifier($this->table)
            . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';

        return [$sql, $bindings];
    }

    /** @return array{string, array<string, mixed>} */
    private function compileSelect(): array
    {
        $bindings = [];
        $index = 0;
        $selectedColumns = $this->columns === []
            ? [['column' => '*', 'alias' => null]]
            : $this->columns;
        $columns = array_map(function (array $column): string {
            $sql = $this->connection->driver()->quoteColumn($column['column']);
            if ($column['alias'] !== null) {
                $sql .= ' AS ' . $this->connection->driver()->quoteIdentifier($column['alias']);
            }

            return $sql;
        }, $selectedColumns);

        $sql = 'SELECT ' . implode(', ', $columns)
            . ' FROM ' . $this->connection->driver()->quoteIdentifier($this->table)
            . $this->compileJoins()
            . $this->compileWheres($bindings, $index);

        if ($this->orders !== []) {
            $orders = array_map(
                fn (array $order): string => $this->connection->driver()->quoteColumn($order['column'])
                    . ' ' . $order['direction'],
                $this->orders
            );
            $sql .= ' ORDER BY ' . implode(', ', $orders);
        }

        $sql .= $this->connection->driver()->limitOffset($this->limitValue, $this->offsetValue);

        return [$sql, $bindings];
    }

    private function compileJoins(): string
    {
        $sql = '';
        foreach ($this->joins as $join) {
            $sql .= ' ' . $join['type'] . ' JOIN '
                . $this->connection->driver()->quoteIdentifier($join['table'])
                . ' ON ' . $this->connection->driver()->quoteColumn($join['first'])
                . ' ' . $join['operator'] . ' '
                . $this->connection->driver()->quoteColumn($join['second']);
        }

        return $sql;
    }

    /** @param array<string, mixed> $bindings */
    private function compileWheres(array &$bindings, int &$index): string
    {
        if ($this->wheres === []) {
            return '';
        }

        $parts = [];
        foreach ($this->wheres as $where) {
            $column = $this->connection->driver()->quoteColumn($where['column']);
            if ($where['type'] === 'null') {
                $expression = $column . ($where['not'] ? ' IS NOT NULL' : ' IS NULL');
            } elseif ($where['type'] === 'in') {
                if ($where['values'] === []) {
                    $expression = $where['not'] ? '1 = 1' : '0 = 1';
                } else {
                    $placeholders = [];
                    foreach ($where['values'] as $value) {
                        $placeholder = ':where_' . $index++;
                        $placeholders[] = $placeholder;
                        $bindings[$placeholder] = $value;
                    }
                    $expression = $column
                        . ($where['not'] ? ' NOT IN (' : ' IN (')
                        . implode(', ', $placeholders) . ')';
                }
            } else {
                $placeholder = ':where_' . $index++;
                $bindings[$placeholder] = $where['value'];
                $expression = $column . ' ' . $where['operator'] . ' ' . $placeholder;
            }

            $parts[] = $where['boolean'] . ' ' . $expression;
        }

        $parts[0] = substr($parts[0], strlen($this->wheres[0]['boolean']) + 1);

        return ' WHERE ' . implode(' ', $parts);
    }
}
