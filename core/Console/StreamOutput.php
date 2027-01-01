<?php

declare(strict_types=1);

namespace Earjon\Console;

use InvalidArgumentException;
use RuntimeException;

final class StreamOutput implements OutputInterface
{
    /** @param resource $stream */
    public function __construct(
        private readonly mixed $stream,
        private readonly bool $colors = false
    )
    {
        if (!is_resource($stream)) {
            throw new InvalidArgumentException('Console output requires a writable stream resource.');
        }
    }

    public function write(string $message): void
    {
        if (fwrite($this->stream, $message) === false) {
            throw new RuntimeException('Console output could not be written.');
        }
    }

    public function writeln(string $message = ''): void
    {
        $this->write($message . PHP_EOL);
    }

    public function success(string $message): void
    {
        $this->writeln($this->colors ? "\033[32m" . $message . "\033[0m" : $message);
    }

    public function error(string $message): void
    {
        $this->writeln($this->colors ? "\033[31m" . $message . "\033[0m" : $message);
    }

    public function progress(int $completed, int $total): void
    {
        $completed = max(0, min($completed, $total));
        $percent = $total === 0 ? 100 : (int) floor(($completed / $total) * 100);
        $this->write(sprintf("\r[%3d%%] %d/%d", $percent, $completed, $total));
        if ($completed >= $total) {
            $this->write(PHP_EOL);
        }
    }
}
