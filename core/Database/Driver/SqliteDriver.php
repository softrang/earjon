<?php

declare(strict_types=1);

namespace Earjon\Database\Driver;

final class SqliteDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'sqlite';
    }

    protected function quoteCharacter(): string
    {
        return '"';
    }

    public function autoIncrementPrimaryKey(string $quotedName): string
    {
        return $quotedName . ' INTEGER PRIMARY KEY AUTOINCREMENT';
    }

    public function limitOffset(?int $limit, int $offset): string
    {
        if ($limit === null && $offset === 0) {
            return '';
        }

        $sql = ' LIMIT ' . ($limit ?? -1);
        if ($offset > 0) {
            $sql .= ' OFFSET ' . $offset;
        }

        return $sql;
    }

    public function tableExistsQuery(string $table): array
    {
        return [
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table",
            [':table' => $table],
        ];
    }
}
