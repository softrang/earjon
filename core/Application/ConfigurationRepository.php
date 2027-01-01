<?php

declare(strict_types=1);

namespace Earjon\Application;

use InvalidArgumentException;

final class ConfigurationRepository
{
    /** @param array<string, mixed> $items */
    public function __construct(private array $items = [])
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if ($key === '') {
            throw new InvalidArgumentException('Configuration keys must not be empty.');
        }

        $value = $this->items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        if ($key === '' || str_contains($key, '..') || str_starts_with($key, '.') || str_ends_with($key, '.')) {
            throw new InvalidArgumentException('Configuration keys must be valid dotted keys.');
        }

        $segments = explode('.', $key);
        $target =& $this->items;
        foreach ($segments as $segment) {
            if ($segment === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/D', $segment)) {
                throw new InvalidArgumentException('Configuration key segments must be valid identifiers.');
            }
            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                $target[$segment] = [];
            }
            $target =& $target[$segment];
        }
        $target = $value;
    }

    public function has(string $key): bool
    {
        if ($key === '') {
            return false;
        }

        $value = $this->items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return false;
            }
            $value = $value[$segment];
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->items;
    }
}
