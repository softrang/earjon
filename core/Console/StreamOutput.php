<?php

declare(strict_types=1);

namespace Earjon\Console;

use InvalidArgumentException;
use RuntimeException;

final class StreamOutput implements OutputInterface
{
    /** @param resource $stream */
    public function __construct(private readonly mixed $stream)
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
}
