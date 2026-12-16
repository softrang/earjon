<?php

declare(strict_types=1);

namespace Earjon\Database\Schema;

use Earjon\Database\Driver\DriverInterface;
use InvalidArgumentException;
use LogicException;

final class TableBlueprint
{
    /** @var list<string> */
    private array $definitions = [];

    /** @var array<string, true> */
    private array $columns = [];

    /** @var list<list<string>> */
    private array $uniqueConstraints = [];

    /** @var list<string>|null */
    private ?array $primaryKey = null;

    private bool $hasAutoPrimaryKey = false;

    public function __construct(private readonly DriverInterface $driver)
    {
    }

    public function id(string $name = 'id'): self
    {
        $this->assertNoPrimaryKey();
        $quotedName = $this->addColumn($name);
        $this->definitions[] = $this->driver->autoIncrementPrimaryKey($quotedName);
        $this->hasAutoPrimaryKey = true;

        return $this;
    }

    public function string(string $name, int $length = 255, bool $nullable = false): self
    {
        if ($length < 1 || $length > 65535) {
            throw new InvalidArgumentException('String column length must be between 1 and 65535.');
        }

        return $this->addTypedColumn($name, 'VARCHAR(' . $length . ')', $nullable);
    }

    public function integer(string $name, bool $nullable = false): self
    {
        return $this->addTypedColumn($name, 'INTEGER', $nullable);
    }

    public function boolean(string $name, bool $nullable = false): self
    {
        return $this->addTypedColumn($name, 'BOOLEAN', $nullable);
    }

    public function text(string $name, bool $nullable = false): self
    {
        return $this->addTypedColumn($name, 'TEXT', $nullable);
    }

    public function timestamp(string $name, bool $nullable = true): self
    {
        return $this->addTypedColumn($name, 'TIMESTAMP', $nullable);
    }

    public function timestamps(): self
    {
        return $this->timestamp('created_at')->timestamp('updated_at');
    }

    public function softDeletes(): self
    {
        return $this->timestamp('deleted_at');
    }

    public function primaryKey(string ...$columns): self
    {
        if ($this->primaryKey !== null || $this->hasAutoPrimaryKey || $columns === []) {
            throw new LogicException('A table can define only one non-empty primary key.');
        }

        foreach ($columns as $column) {
            $this->assertColumnExists($column);
        }
        $this->primaryKey = $columns;

        return $this;
    }

    public function unique(string ...$columns): self
    {
        if ($columns === []) {
            throw new InvalidArgumentException('A unique constraint must include at least one column.');
        }
        foreach ($columns as $column) {
            $this->assertColumnExists($column);
        }
        $this->uniqueConstraints[] = $columns;

        return $this;
    }

    public function compile(): string
    {
        if ($this->definitions === []) {
            throw new LogicException('A table must define at least one column.');
        }

        $definitions = $this->definitions;
        if ($this->primaryKey !== null) {
            $definitions[] = 'PRIMARY KEY (' . implode(', ', array_map(
                $this->driver->quoteSimpleIdentifier(...),
                $this->primaryKey
            )) . ')';
        }
        foreach ($this->uniqueConstraints as $columns) {
            $definitions[] = 'UNIQUE (' . implode(', ', array_map(
                $this->driver->quoteSimpleIdentifier(...),
                $columns
            )) . ')';
        }

        return implode(', ', $definitions);
    }

    private function addTypedColumn(string $name, string $type, bool $nullable): self
    {
        $quotedName = $this->addColumn($name);
        $this->definitions[] = $quotedName . ' ' . $type . ($nullable ? ' NULL' : ' NOT NULL');

        return $this;
    }

    private function addColumn(string $name): string
    {
        $quotedName = $this->driver->quoteSimpleIdentifier($name);
        if (isset($this->columns[$name])) {
            throw new InvalidArgumentException(sprintf('Column "%s" is already defined.', $name));
        }
        $this->columns[$name] = true;

        return $quotedName;
    }

    private function assertColumnExists(string $column): void
    {
        if (!isset($this->columns[$column])) {
            throw new InvalidArgumentException(sprintf('Constraint column "%s" is not defined.', $column));
        }
    }

    private function assertNoPrimaryKey(): void
    {
        if ($this->primaryKey !== null || $this->hasAutoPrimaryKey) {
            throw new LogicException('A table can define only one primary key.');
        }
    }
}
