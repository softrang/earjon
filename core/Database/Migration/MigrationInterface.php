<?php

declare(strict_types=1);

namespace Earjon\Database\Migration;

use Earjon\Database\ConnectionInterface;

interface MigrationInterface
{
    public function up(ConnectionInterface $connection): void;

    public function down(ConnectionInterface $connection): void;
}
