<?php

declare(strict_types=1);

namespace Earjon\Console;

use RuntimeException;

final class ProcessRunner
{
    /**
     * @param list<string> $command
     */
    public function run(array $command, string $workingDirectory): int
    {
        $process = proc_open($command, [
            0 => ['file', 'php://stdin', 'r'],
            1 => ['file', 'php://stdout', 'w'],
            2 => ['file', 'php://stderr', 'w'],
        ], $pipes, $workingDirectory);
        if (!is_resource($process)) {
            throw new RuntimeException('The requested process could not be started.');
        }

        return proc_close($process);
    }
}
