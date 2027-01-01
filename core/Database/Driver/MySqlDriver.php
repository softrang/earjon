<?php

declare(strict_types=1);

namespace Earjon\Database\Driver;

final class MySqlDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'mysql';
    }

    protected function quoteCharacter(): string
    {
        return '`';
    }

    public function autoIncrementPrimaryKey(string $quotedName): string
    {
        return $quotedName . ' BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    }

    public function limitOffset(?int $limit, int $offset): string
    {
        if ($limit === null && $offset === 0) {
            return '';
        }

        $sql = ' LIMIT ' . ($limit ?? '18446744073709551615');
        if ($offset > 0) {
            $sql .= ' OFFSET ' . $offset;
        }

        return $sql;
    }

    public function tableExistsQuery(string $table): array
    {
        return [
            'SELECT TABLE_NAME FROM information_schema.tables '
                . 'WHERE table_schema = DATABASE() AND table_name = :table',
            [':table' => $table],
        ];
    }
}
