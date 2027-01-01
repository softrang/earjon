<?php

declare(strict_types=1);

namespace Earjon\Console;

use InvalidArgumentException;
use RuntimeException;

final readonly class ConsoleInput
{
    /** @param resource $stream */
    public function __construct(private mixed $stream = STDIN)
    {
        if (!is_resource($stream)) {
            throw new InvalidArgumentException('Interactive input requires a readable stream.');
        }
    }

    public function ask(string $prompt, ?string $default = null): string
    {
        fwrite(STDOUT, $prompt . ($default === null ? ': ' : ' [' . $default . ']: '));
        $line = fgets($this->stream);
        if ($line === false) {
            throw new RuntimeException('Interactive input could not be read.');
        }
        $answer = rtrim($line, "\r\n");
        if ($answer === '' && $default !== null) {
            return $default;
        }

        return $answer;
    }

    public function confirm(string $prompt, bool $default = false): bool
    {
        $answer = strtolower(trim($this->ask($prompt, $default ? 'y' : 'n')));

        return match ($answer) {
            'y', 'yes', 'true', '1' => true,
            'n', 'no', 'false', '0' => false,
            default => $default,
        };
    }
}
