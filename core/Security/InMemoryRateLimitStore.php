<?php

declare(strict_types=1);

namespace Earjon\Security;

use InvalidArgumentException;

final class InMemoryRateLimitStore implements RateLimitStoreInterface
{
    /** @var array<string, array{bucket: int, count: int}> */
    private array $buckets = [];

    public function hit(string $key, int $windowSeconds, int $now): RateLimitState
    {
        if ($key === '' || $windowSeconds < 1 || $now < 0) {
            throw new InvalidArgumentException('Rate-limit keys, windows, and timestamps must be valid.');
        }

        $bucket = intdiv($now, $windowSeconds);
        $entry = $this->buckets[$key] ?? null;
        if ($entry === null || $entry['bucket'] !== $bucket) {
            $entry = ['bucket' => $bucket, 'count' => 0];
        }
        $entry['count']++;
        $this->buckets[$key] = $entry;

        if (count($this->buckets) > 1024) {
            foreach ($this->buckets as $storedKey => $stored) {
                if ($stored['bucket'] < $bucket - 1) {
                    unset($this->buckets[$storedKey]);
                }
            }
        }

        return new RateLimitState($entry['count'], ($bucket + 1) * $windowSeconds);
    }
}
