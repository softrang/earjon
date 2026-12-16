<?php

declare(strict_types=1);

namespace Earjon\Database\Seeder;

use Earjon\Database\ConnectionInterface;

interface SeederInterface
{
    public function run(ConnectionInterface $connection): void;
}
