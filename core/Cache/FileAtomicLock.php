<?php

declare(strict_types=1);

namespace Earjon\Cache;

use Earjon\Storage\LocalFilesystem;
use InvalidArgumentException;

final class FileAtomicLock implements AtomicLockInterface
{
    private readonly LocalFilesystem $filesystem;

    public function __construct(string $directory)
    {
        $this->filesystem = new LocalFilesystem($directory);
    }

    public function acquire(string $key, int $ttlSeconds): bool
    {
        $this->validate($key, $ttlSeconds);
        $path = $this->pathFor($key);
        if ($this->isLocked($key)) {
            return false;
        }
        $this->filesystem->write($path, (string) (time() + $ttlSeconds));

        return true;
    }

    public function release(string $key): bool
    {
        return $this->filesystem->delete($this->pathFor($key));
    }

    public function isLocked(string $key): bool
    {
        $path = $this->pathFor($key);
        if (!$this->filesystem->exists($path)) {
            return false;
        }
        $expiresAt = filter_var($this->filesystem->read($path), FILTER_VALIDATE_INT);
        if (!is_int($expiresAt) || $expiresAt <= time()) {
            $this->filesystem->delete($path);
            return false;
        }

        return true;
    }

    private function validate(string $key, int $ttlSeconds): void
    {
        if ($key === '' || $ttlSeconds < 1) {
            throw new InvalidArgumentException('Lock keys and TTL values must be positive.');
        }
    }

    private function pathFor(string $key): string
    {
        return 'locks/' . hash('sha256', $key) . '.lock';
    }
}
