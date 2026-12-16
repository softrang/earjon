<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\Generator\ProjectGenerator;
use Earjon\Console\OutputInterface;

final class NewProjectCommand implements CommandInterface
{
    public function __construct(private readonly ProjectGenerator $generator = new ProjectGenerator())
    {
    }

    public function name(): string
    {
        return 'new';
    }

    public function description(): string
    {
        return 'Create a new EARJON application.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 1) {
            $output->writeln('Usage: earjon new <directory>');

            return 2;
        }

        $directory = $input->argument(0);
        if ($directory === null) {
            $output->writeln('A project directory is required.');

            return 2;
        }
        $path = $this->generator->generate($directory);
        $output->writeln('Created EARJON project at ' . $path);

        return 0;
    }
}
