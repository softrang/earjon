<?php

declare(strict_types=1);

namespace Earjon\Application;

use InvalidArgumentException;
use RuntimeException;

/**
 * Loads simple KEY=value files without replacing values supplied by the process environment.
 */
final class EnvironmentLoader
{
    public static function load(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException(sprintf('Environment file "%s" must be a readable regular file.', $path));
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException(sprintf('Environment file "%s" could not be read.', $path));
        }
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        $variables = [];
        $lines = preg_split('/\r\n|\n|\r/', $contents);
        if ($lines === false) {
            throw new RuntimeException(sprintf('Environment file "%s" could not be parsed.', $path));
        }

        foreach ($lines as $offset => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$/D', $line, $matches) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Environment file "%s" has an invalid entry on line %d.',
                    $path,
                    $offset + 1
                ));
            }

            $key = $matches[1];
            if (array_key_exists($key, $variables)) {
                throw new InvalidArgumentException(sprintf(
                    'Environment file "%s" defines "%s" more than once.',
                    $path,
                    $key
                ));
            }
            $value = self::parseValue(trim($matches[2]), $path, $offset + 1);
            if (str_contains($value, "\0")) {
                throw new InvalidArgumentException(sprintf(
                    'Environment file "%s" contains a null byte on line %d.',
                    $path,
                    $offset + 1
                ));
            }
            $variables[$key] = $value;
        }

        foreach ($variables as $key => $value) {
            $existingValue = getenv($key);
            if ($existingValue !== false) {
                continue;
            }
            if (array_key_exists($key, $_ENV) || array_key_exists($key, $_SERVER)) {
                $existingValue = $_ENV[$key] ?? $_SERVER[$key];
                if (!is_string($existingValue)) {
                    throw new InvalidArgumentException(sprintf(
                        'Existing environment value "%s" must be a string.',
                        $key
                    ));
                }
                if (!putenv($key . '=' . $existingValue)) {
                    throw new RuntimeException(sprintf('Environment variable "%s" could not be set.', $key));
                }
                continue;
            }
            if (!putenv($key . '=' . $value)) {
                throw new RuntimeException(sprintf('Environment variable "%s" could not be set.', $key));
            }
            $_ENV[$key] = $value;
        }
    }

    private static function parseValue(string $value, string $path, int $line): string
    {
        if ($value === '') {
            return '';
        }

        if ($value[0] === '"' || $value[0] === "'") {
            if (preg_match('~^([\'"])(.*?)\1(?:\s+#.*)?$~sD', $value, $matches) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Environment file "%s" has an unterminated quoted value on line %d.',
                    $path,
                    $line
                ));
            }

            return $matches[2];
        }

        $uncommented = preg_replace('/\s+#.*$/', '', $value);

        return trim($uncommented ?? $value);
    }
}
