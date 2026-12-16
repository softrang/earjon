<?php

declare(strict_types=1);

namespace Earjon\Database\Driver;

final class PostgreSqlDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'pgsql';
    }

    protected function quoteCharacter(): string
    {
        return '"';
    }

    public function autoIncrementPrimaryKey(string $quotedName): string
    {
        return $quotedName . ' BIGSERIAL PRIMARY KEY';
    }

    public function limitOffset(?int $limit, int $offset): string
    {
        $sql = $limit === null ? '' : ' LIMIT ' . $limit;
        if ($offset > 0) {
            $sql .= ' OFFSET ' . $offset;
        }

        return $sql;
    }
}
