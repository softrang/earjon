<?php

declare(strict_types=1);

namespace Earjon\Console;

use InvalidArgumentException;

final class ConsoleKernel
{
    /** @var array<string, CommandInterface> */
    private array $commands = [];

    public function register(CommandInterface $command): self
    {
        $name = $command->name();
        if (preg_match('/^[a-z][a-z0-9:_-]*$/D', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Command name "%s" is invalid.', $name));
        }
        if (isset($this->commands[$name])) {
            throw new InvalidArgumentException(sprintf('Command "%s" is already registered.', $name));
        }

        $this->commands[$name] = $command;

        return $this;
    }

    /** @param list<string> $argv */
    public function run(array $argv, OutputInterface $output): int
    {
        array_shift($argv);
        $commandName = array_shift($argv);
        if ($commandName === null || in_array($commandName, ['list', '--help', '-h'], true)) {
            $this->renderCommandList($output);

            return 0;
        }
        if ($commandName === 'help') {
            $requestedName = array_shift($argv);
            if ($requestedName === null) {
                $this->renderCommandList($output);

                return 0;
            }
            if (!isset($this->commands[$requestedName])) {
                $output->writeln(sprintf('Unknown command "%s".', $requestedName));

                return 2;
            }
            $output->writeln($this->commands[$requestedName]->name());
            $output->writeln($this->commands[$requestedName]->description());
            if (method_exists($this->commands[$requestedName], 'usage')) {
                $output->writeln('Usage: earjon ' . $this->commands[$requestedName]->usage());
            }

            return 0;
        }
        if (!isset($this->commands[$commandName])) {
            $output->writeln(sprintf('Unknown command "%s". Run "earjon list" to see available commands.', $commandName));

            return 2;
        }

        try {
            $input = CommandInput::parse($argv);
        } catch (InvalidArgumentException $exception) {
            $output->writeln('Invalid command input: ' . $exception->getMessage());

            return 2;
        }

        try {
            return $this->commands[$commandName]->execute($input, $output);
        } catch (InvalidArgumentException $exception) {
            $output->writeln('Invalid command input: ' . $exception->getMessage());

            return 2;
        }
    }

    /** @return list<CommandInterface> */
    public function commands(): array
    {
        $commands = array_values($this->commands);
        usort($commands, static fn (CommandInterface $left, CommandInterface $right): int =>
            $left->name() <=> $right->name()
        );

        return $commands;
    }

    private function renderCommandList(OutputInterface $output): void
    {
        $output->writeln('EARJON command line');
        foreach ($this->commands() as $command) {
            $output->writeln(sprintf('  %-24s %s', $command->name(), $command->description()));
        }
        $output->writeln('Run "earjon help <command>" for command details.');
    }
}
