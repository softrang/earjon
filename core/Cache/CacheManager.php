<?php

declare(strict_types=1);

namespace Earjon\Cache;

use Closure;
use InvalidArgumentException;
use LogicException;

final class CacheManager
{
    /** @param array<string, CacheStoreInterface> $stores */
    public function __construct(
        private readonly array $stores,
        private readonly string $defaultStore = 'default'
    ) {
        if ($stores === [] || !isset($stores[$defaultStore])) {
            throw new InvalidArgumentException('The default cache store must be configured.');
        }
        foreach ($stores as $name => $store) {
            if (!is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $name) !== 1
                || !$store instanceof CacheStoreInterface) {
                throw new InvalidArgumentException('Cache stores require valid names and store adapters.');
            }
        }
    }

    public function store(?string $name = null): CacheStoreInterface
    {
        $name ??= $this->defaultStore;
        if (!isset($this->stores[$name])) {
            throw new LogicException(sprintf('Cache store "%s" is not configured.', $name));
        }

        return $this->stores[$name];
    }

    public function get(string $key, mixed $default = null, ?string $store = null): mixed
    {
        return $this->store($store)->get($key, $default);
    }

    public function put(string $key, mixed $value, ?int $ttlSeconds = null, ?string $store = null): void
    {
        $this->store($store)->put($key, $value, $ttlSeconds);
    }

    public function has(string $key, ?string $store = null): bool
    {
        return $this->store($store)->has($key);
    }

    public function delete(string $key, ?string $store = null): bool
    {
        return $this->store($store)->delete($key);
    }

    public function clear(?string $store = null): void
    {
        $this->store($store)->clear();
    }

    /** @param callable(): mixed $resolver */
    public function remember(
        string $key,
        callable $resolver,
        ?int $ttlSeconds = null,
        ?string $store = null
    ): mixed {
        $cache = $this->store($store);
        if ($cache->has($key)) {
            return $cache->get($key);
        }

        $value = Closure::fromCallable($resolver)();
        $cache->put($key, $value, $ttlSeconds);

        return $value;
    }
}
