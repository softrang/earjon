<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProjectContext;
use Earjon\Database\ConnectionManager;
use Earjon\Database\Migration\MigrationInterface;
use Earjon\Database\Migration\MigrationRunner;
use InvalidArgumentException;
use RuntimeException;

final class MigrateStatusCommand implements CommandInterface
{
    public function __construct(private readonly ProjectContext $project)
    {
    }

    public function name(): string
    {
        return 'migrate:status';
    }

    public function description(): string
    {
        return 'Display applied and pending database migrations.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('migrate:status does not accept positional arguments.');
        }
        $application = $this->project->application();
        $connections = $application->container()->get(ConnectionManager::class);
        if (!$connections instanceof ConnectionManager) {
            throw new RuntimeException('The project container did not provide a ConnectionManager.');
        }
        $runner = new MigrationRunner($connections->connection());
        $status = $runner->status($this->loadMigrations());
        $output->writeln(sprintf('%-10s %-8s %s', 'STATUS', 'BATCH', 'MIGRATION'));
        foreach ($status as $row) {
            $output->writeln(sprintf(
                '%-10s %-8s %s',
                ($row['missing'] ?? false) ? 'MISSING' : ($row['applied'] ? 'Applied' : 'Pending'),
                $row['batch'] === null ? '-' : (string) $row['batch'],
                $row['name']
            ));
        }

        return 0;
    }

    /** @return array<string, MigrationInterface> */
    private function loadMigrations(): array
    {
        $directory = $this->project->path('database/migrations');
        if (!is_dir($directory)) {
            return [];
        }
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.php');
        if ($files === false) {
            throw new RuntimeException('Migration files could not be listed.');
        }
        sort($files, SORT_STRING);
        $migrations = [];
        foreach ($files as $file) {
            $migration = require $file;
            if (!$migration instanceof MigrationInterface) {
                throw new RuntimeException(sprintf(
                    'Migration file "%s" must return a MigrationInterface instance.',
                    basename($file)
                ));
            }
            $migrations[basename($file, '.php')] = $migration;
        }

        return $migrations;
    }
}
