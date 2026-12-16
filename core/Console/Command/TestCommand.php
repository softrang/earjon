<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProcessRunner;
use Earjon\Console\ProjectContext;
use InvalidArgumentException;
use RuntimeException;

final class TestCommand implements CommandInterface
{
    public function __construct(
        private readonly ProjectContext $project,
        private readonly ProcessRunner $processes = new ProcessRunner()
    ) {
    }

    public function name(): string
    {
        return 'test';
    }

    public function description(): string
    {
        return 'Run the project PHPUnit test suite.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('test does not accept positional arguments.');
        }
        $phpunit = $this->project->path('vendor/phpunit/phpunit/phpunit');
        if (!is_file($phpunit)) {
            throw new RuntimeException('PHPUnit is not installed; run composer install in the project.');
        }

        return $this->processes->run([PHP_BINARY, $phpunit], $this->project->root());
    }
}
