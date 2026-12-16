<?php

declare(strict_types=1);

namespace Earjon\Console;

use InvalidArgumentException;

final readonly class CommandInput
{
    /**
     * @param list<string> $arguments
     * @param array<string, string|bool> $options
     */
    private function __construct(
        private array $arguments,
        private array $options
    ) {
    }

    /** @param list<string> $tokens */
    public static function parse(array $tokens): self
    {
        $arguments = [];
        $options = [];
        $parseOptions = true;

        for ($index = 0, $count = count($tokens); $index < $count; $index++) {
            $token = $tokens[$index];
            if (!is_string($token)) {
                throw new InvalidArgumentException('Command arguments must be strings.');
            }
            if ($parseOptions && $token === '--') {
                $parseOptions = false;
                continue;
            }
            if (!$parseOptions || !str_starts_with($token, '--')) {
                $arguments[] = $token;
                continue;
            }

            $option = substr($token, 2);
            $equalsAt = strpos($option, '=');
            $value = null;
            if ($equalsAt !== false) {
                $value = substr($option, $equalsAt + 1);
                $option = substr($option, 0, $equalsAt);
            }
            if (preg_match('/^[a-z][a-z0-9-]*$/D', $option) !== 1) {
                throw new InvalidArgumentException(sprintf('Option "%s" is invalid.', $token));
            }
            if (array_key_exists($option, $options)) {
                throw new InvalidArgumentException(sprintf('Option "--%s" was provided more than once.', $option));
            }
            if ($value === null && isset($tokens[$index + 1])
                && is_string($tokens[$index + 1])
                && !str_starts_with($tokens[$index + 1], '--')) {
                $value = $tokens[++$index];
            }
            $options[$option] = $value ?? true;
        }

        return new self($arguments, $options);
    }

    public function argument(int $index, ?string $default = null): ?string
    {
        if ($index < 0) {
            throw new InvalidArgumentException('Command argument indexes must not be negative.');
        }

        return $this->arguments[$index] ?? $default;
    }

    public function option(string $name, string|bool|null $default = null): string|bool|null
    {
        return $this->options[$name] ?? $default;
    }

    public function hasOption(string $name): bool
    {
        return array_key_exists($name, $this->options);
    }

    /** @param list<string> $allowed */
    public function assertOnlyOptions(array $allowed): void
    {
        foreach (array_keys($this->options) as $name) {
            if (!in_array($name, $allowed, true)) {
                throw new InvalidArgumentException(sprintf('Option "--%s" is not supported.', $name));
            }
        }
    }

    public function argumentCount(): int
    {
        return count($this->arguments);
    }
}
