<?php

declare(strict_types=1);

namespace Earjon\Database\Seeder;

use Earjon\Database\ConnectionInterface;
use InvalidArgumentException;

final class SeederRunner
{
    public function __construct(private readonly ConnectionInterface $connection)
    {
    }

    /** @param iterable<SeederInterface> $seeders */
    public function run(iterable $seeders): void
    {
        foreach ($seeders as $seeder) {
            if (!$seeder instanceof SeederInterface) {
                throw new InvalidArgumentException('Every seeder must implement SeederInterface.');
            }

            $this->connection->transaction(
                static fn (ConnectionInterface $connection): mixed => $seeder->run($connection)
            );
        }
    }
}
