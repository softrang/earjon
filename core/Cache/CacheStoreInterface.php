<?php

declare(strict_types=1);

namespace Earjon\Cache;

interface CacheStoreInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function put(string $key, mixed $value, ?int $ttlSeconds = null): void;

    public function has(string $key): bool;

    public function delete(string $key): bool;

    public function clear(): void;
}
