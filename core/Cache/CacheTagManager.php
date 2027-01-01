<?php

declare(strict_types=1);

namespace Earjon\Cache;

use InvalidArgumentException;

final class CacheTagManager
{
    /** @param list<string> $tags */
    public function __construct(
        private readonly CacheStoreInterface $store,
        private readonly array $tags
    ) {
        foreach ($tags as $tag) {
            if ($tag === '') {
                throw new InvalidArgumentException('Cache tags must not be empty.');
            }
        }
    }

    public function put(string $key, mixed $value, ?int $ttlSeconds = null): void
    {
        foreach ($this->tags as $tag) {
            $tagKey = 'earjon.cache.tag.' . hash('sha256', $tag);
            $keys = $this->store->get($tagKey, []);
            $keys = is_array($keys) ? $keys : [];
            $keys = array_values(array_unique(array_filter(
                $keys,
                static fn (mixed $taggedKey): bool => is_string($taggedKey)
            )));
            if (!in_array($key, $keys, true)) {
                $keys[] = $key;
            }
            $this->store->put($tagKey, $keys, $ttlSeconds);
        }
        $this->store->put($key, $value, $ttlSeconds);
    }

    public function invalidate(): int
    {
        $deleted = 0;
        $keysToDelete = [];
        foreach ($this->tags as $tag) {
            $tagKey = 'earjon.cache.tag.' . hash('sha256', $tag);
            $keys = $this->store->get($tagKey, []);
            if (is_array($keys)) {
                foreach ($keys as $key) {
                    if (is_string($key)) {
                        $keysToDelete[$key] = true;
                    }
                }
            }
            $this->store->delete($tagKey);
        }
        foreach (array_keys($keysToDelete) as $key) {
            $deleted += $this->store->delete($key) ? 1 : 0;
        }

        return $deleted;
    }
}
