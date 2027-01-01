<?php

declare(strict_types=1);

namespace Earjon\Cache;

interface AtomicLockInterface
{
    public function acquire(string $key, int $ttlSeconds): bool;

    public function release(string $key): bool;

    public function isLocked(string $key): bool;
}
