<?php

declare(strict_types=1);

namespace Earjon\Cache;

use Earjon\Storage\LocalFilesystem;
use InvalidArgumentException;
use JsonException;
use UnexpectedValueException;

final class FileCacheStore implements CacheStoreInterface
{
    private readonly LocalFilesystem $filesystem;
    private readonly string $directory;

    public function __construct(string $directory)
    {
        $this->filesystem = new LocalFilesystem($directory);
        $resolvedDirectory = realpath($directory);
        if ($resolvedDirectory === false) {
            throw new \RuntimeException('The cache directory could not be resolved.');
        }
        $this->directory = $resolvedDirectory;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $path = $this->pathFor($key);
        if (!$this->filesystem->exists($path)) {
            return $default;
        }

        $entry = json_decode($this->filesystem->read($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($entry)
            || !array_key_exists('expires_at', $entry)
            || !array_key_exists('value', $entry)
            || ($entry['expires_at'] !== null && !is_int($entry['expires_at']))) {
            throw new UnexpectedValueException('The cache entry has an invalid structure.');
        }
        if ($entry['expires_at'] !== null && $entry['expires_at'] <= time()) {
            $this->filesystem->delete($path);

            return $default;
        }

        return $entry['value'];
    }

    public function put(string $key, mixed $value, ?int $ttlSeconds = null): void
    {
        $now = time();
        if ($ttlSeconds !== null && $ttlSeconds < 0) {
            throw new InvalidArgumentException('Cache TTL values must not be negative.');
        }
        if ($ttlSeconds !== null && $ttlSeconds > PHP_INT_MAX - $now) {
            throw new InvalidArgumentException('The cache TTL exceeds the supported timestamp range.');
        }

        try {
            $contents = json_encode([
                'expires_at' => $ttlSeconds === null ? null : $now + $ttlSeconds,
                'value' => $value,
            ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Cache values must be JSON-serializable.', 0, $exception);
        }

        $this->filesystem->write($this->pathFor($key), $contents);
    }

    public function has(string $key): bool
    {
        $missing = new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function delete(string $key): bool
    {
        return $this->filesystem->delete($this->pathFor($key));
    }

    public function clear(): void
    {
        foreach (new \DirectoryIterator($this->directory) as $entry) {
            if ($entry->isDot() || !$entry->isFile()
                || preg_match('/^[a-f0-9]{64}\.json$/D', $entry->getFilename()) !== 1) {
                continue;
            }

            $this->filesystem->delete($entry->getFilename());
        }
    }

    private function pathFor(string $key): string
    {
        if ($key === '') {
            throw new InvalidArgumentException('Cache keys must not be empty.');
        }

        return hash('sha256', $key) . '.json';
    }
}
