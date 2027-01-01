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

final class MigrateRollbackCommand implements CommandInterface
{
    public function __construct(private readonly ProjectContext $project)
    {
    }

    public function name(): string
    {
        return 'migrate:rollback';
    }

    public function description(): string
    {
        return 'Rollback the latest migration batch or a requested number of batches.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions(['steps']);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('migrate:rollback does not accept positional arguments.');
        }
        $stepsValue = $input->option('steps', '1');
        if (!is_string($stepsValue) || filter_var($stepsValue, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('--steps must be a positive integer.');
        }
        $steps = (int) $stepsValue;
        if ($steps < 1) {
            throw new InvalidArgumentException('--steps must be a positive integer.');
        }

        $application = $this->project->application();
        $connections = $application->container()->get(ConnectionManager::class);
        if (!$connections instanceof ConnectionManager) {
            throw new RuntimeException('The project container did not provide a ConnectionManager.');
        }
        $runner = new MigrationRunner($connections->connection());
        $rolledBack = $runner->rollback($this->loadMigrations(), $steps);
        foreach ($rolledBack as $name) {
            $output->writeln('Rolled back ' . $name);
        }
        if ($rolledBack === []) {
            $output->writeln('Nothing to rollback.');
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
