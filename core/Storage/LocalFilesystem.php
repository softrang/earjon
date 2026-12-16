<?php

declare(strict_types=1);

namespace Earjon\Storage;

use InvalidArgumentException;
use RuntimeException;

final class LocalFilesystem implements FilesystemInterface
{
    private readonly string $root;

    public function __construct(string $root)
    {
        if ($root === '') {
            throw new InvalidArgumentException('A storage root directory is required.');
        }
        if (!is_dir($root) && !mkdir($root, 0700, true) && !is_dir($root)) {
            throw new RuntimeException(sprintf('Storage directory "%s" could not be created.', $root));
        }
        $resolvedRoot = realpath($root);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new RuntimeException('The storage root directory could not be resolved.');
        }

        $this->root = rtrim($resolvedRoot, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
    }

    public function write(string $path, string $contents): void
    {
        $segments = $this->segments($path);
        $parent = $this->ensureParent(array_slice($segments, 0, -1));
        $target = $parent . DIRECTORY_SEPARATOR . $segments[array_key_last($segments)];
        $this->assertSafeTarget($target);

        $handle = fopen($target, 'c+b');
        if ($handle === false) {
            throw new RuntimeException(sprintf('File "%s" could not be opened for writing.', $path));
        }

        try {
            if (!flock($handle, LOCK_EX) || !ftruncate($handle, 0) || fseek($handle, 0) !== 0) {
                throw new RuntimeException(sprintf('File "%s" could not be prepared for writing.', $path));
            }
            $length = strlen($contents);
            $offset = 0;
            while ($offset < $length) {
                $written = fwrite($handle, substr($contents, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException(sprintf('File "%s" could not be written.', $path));
                }
                $offset += $written;
            }
            if (!fflush($handle)) {
                throw new RuntimeException(sprintf('File "%s" could not be flushed.', $path));
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function read(string $path): string
    {
        $target = $this->existingFile($path);
        if ($target === null) {
            throw new RuntimeException(sprintf('File "%s" does not exist.', $path));
        }

        $handle = fopen($target, 'rb');
        if ($handle === false) {
            throw new RuntimeException(sprintf('File "%s" could not be opened for reading.', $path));
        }

        try {
            if (!flock($handle, LOCK_SH)) {
                throw new RuntimeException(sprintf('File "%s" could not be locked for reading.', $path));
            }
            $contents = stream_get_contents($handle);
            if ($contents === false) {
                throw new RuntimeException(sprintf('File "%s" could not be read.', $path));
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return $contents;
    }

    public function exists(string $path): bool
    {
        return $this->existingFile($path) !== null;
    }

    public function delete(string $path): bool
    {
        $target = $this->existingFile($path);
        if ($target === null) {
            return false;
        }
        if (!unlink($target)) {
            throw new RuntimeException(sprintf('File "%s" could not be deleted.', $path));
        }

        return true;
    }

    public function size(string $path): int
    {
        $target = $this->existingFile($path);
        if ($target === null) {
            throw new RuntimeException(sprintf('File "%s" does not exist.', $path));
        }

        $size = filesize($target);
        if ($size === false) {
            throw new RuntimeException(sprintf('The size of file "%s" could not be read.', $path));
        }

        return $size;
    }

    /** @return non-empty-list<string> */
    private function segments(string $path): array
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\')
            || str_contains($path, ':') || preg_match('/[\x00-\x1f\x7f]/', $path) === 1) {
            throw new InvalidArgumentException('Storage paths must be safe, relative paths.');
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..'
                || preg_match('/[. ]$/D', $segment) === 1
                || preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\..*)?$/iD', $segment) === 1) {
                throw new InvalidArgumentException('Storage paths must not contain empty or unsafe segments.');
            }
        }

        return $segments;
    }

    /** @param list<string> $segments */
    private function ensureParent(array $segments): string
    {
        $current = $this->root;
        foreach ($segments as $segment) {
            $candidate = $current . DIRECTORY_SEPARATOR . $segment;
            if (is_link($candidate)) {
                $resolved = realpath($candidate);
                if ($resolved === false || !$this->isWithinRoot($resolved) || !is_dir($resolved)) {
                    throw new RuntimeException('A storage directory resolves outside the configured root.');
                }
                $current = $resolved;
                continue;
            }
            if (!is_dir($candidate)) {
                if (file_exists($candidate)
                    || (!mkdir($candidate, 0700) && !is_dir($candidate))) {
                    throw new RuntimeException(sprintf('Storage directory "%s" could not be created.', $segment));
                }
            }

            $resolved = realpath($candidate);
            if ($resolved === false || !$this->isWithinRoot($resolved) || !is_dir($resolved)) {
                throw new RuntimeException('A storage directory resolves outside the configured root.');
            }
            $current = $resolved;
        }

        return $current;
    }

    private function existingFile(string $path): ?string
    {
        $segments = $this->segments($path);
        $candidate = $this->root . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments);
        if (is_link($candidate)) {
            throw new RuntimeException('Symbolic links are not supported as stored files.');
        }
        if (!file_exists($candidate)) {
            return null;
        }

        $resolved = realpath($candidate);
        if ($resolved === false || !$this->isWithinRoot($resolved) || !is_file($resolved)) {
            throw new RuntimeException('The requested storage path is not a file within the configured root.');
        }

        return $resolved;
    }

    private function assertSafeTarget(string $target): void
    {
        if (is_link($target)) {
            throw new RuntimeException('Symbolic links are not supported as stored files.');
        }
        if (file_exists($target)) {
            $resolved = realpath($target);
            if ($resolved === false || !$this->isWithinRoot($resolved) || !is_file($resolved)) {
                throw new RuntimeException('The requested storage path is not a file within the configured root.');
            }
        }
    }

    private function isWithinRoot(string $path): bool
    {
        $root = rtrim($this->root, DIRECTORY_SEPARATOR);
        $prefix = $root . DIRECTORY_SEPARATOR;
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
            $prefix = strtolower($prefix);
        }

        return $path === $root || str_starts_with($path, $prefix);
    }
}
