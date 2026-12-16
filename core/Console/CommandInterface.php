<?php

declare(strict_types=1);

namespace Earjon\Console;

interface CommandInterface
{
    public function name(): string;

    public function description(): string;

    public function execute(CommandInput $input, OutputInterface $output): int;
}
