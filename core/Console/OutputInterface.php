<?php

declare(strict_types=1);

namespace Earjon\Console;

interface OutputInterface
{
    public function write(string $message): void;

    public function writeln(string $message = ''): void;
}
