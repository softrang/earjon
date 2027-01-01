<?php

declare(strict_types=1);

namespace Earjon\Database\Driver;

use InvalidArgumentException;

abstract class AbstractDriver implements DriverInterface
{
    abstract protected function quoteCharacter(): string;
    abstract public function tableExistsQuery(string $table): array;

    public function quoteIdentifier(string $identifier): string
    {
        $parts = explode('.', $identifier);
        foreach ($parts as $part) {
            $this->assertSimpleIdentifier($part, $identifier);
        }

        $quote = $this->quoteCharacter();

        return implode('.', array_map(
            static fn (string $part): string => $quote . $part . $quote,
            $parts
        ));
    }

    public function quoteSimpleIdentifier(string $identifier): string
    {
        $this->assertSimpleIdentifier($identifier, $identifier);

        return $this->quoteCharacter() . $identifier . $this->quoteCharacter();
    }

    public function quoteColumn(string $column): string
    {
        if ($column === '*') {
            return '*';
        }
        if (str_ends_with($column, '.*')) {
            return $this->quoteIdentifier(substr($column, 0, -2)) . '.*';
        }

        return $this->quoteIdentifier($column);
    }

    private function assertSimpleIdentifier(string $part, string $identifier): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part) !== 1) {
            throw new InvalidArgumentException(sprintf('Unsafe SQL identifier "%s".', $identifier));
        }
    }
}
