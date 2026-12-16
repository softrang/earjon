<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProjectContext;
use Earjon\Database\ConnectionManager;
use Earjon\Database\Seeder\SeederInterface;
use Earjon\Database\Seeder\SeederRunner;
use InvalidArgumentException;
use RuntimeException;

final class SeedCommand implements CommandInterface
{
    public function __construct(private readonly ProjectContext $project)
    {
    }

    public function name(): string
    {
        return 'db:seed';
    }

    public function description(): string
    {
        return 'Run project database seeders.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('db:seed does not accept positional arguments.');
        }
        $connections = $this->project->application()->container()->get(ConnectionManager::class);
        if (!$connections instanceof ConnectionManager) {
            throw new RuntimeException('The project container did not provide a ConnectionManager.');
        }
        $seeders = $this->loadSeeders();
        (new SeederRunner($connections->connection()))->run($seeders);
        $output->writeln(sprintf('Ran %d seeder(s).', count($seeders)));

        return 0;
    }

    /** @return list<SeederInterface> */
    private function loadSeeders(): array
    {
        $directory = $this->project->path('database/seeders');
        if (!is_dir($directory)) {
            return [];
        }
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.php');
        if ($files === false) {
            throw new RuntimeException('Seeder files could not be listed.');
        }
        sort($files, SORT_STRING);
        $seeders = [];
        foreach ($files as $file) {
            $seeder = require $file;
            if (!$seeder instanceof SeederInterface) {
                throw new RuntimeException(sprintf(
                    'Seeder file "%s" must return a SeederInterface instance.',
                    basename($file)
                ));
            }
            $seeders[] = $seeder;
        }

        return $seeders;
    }
}
