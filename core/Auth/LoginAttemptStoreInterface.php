<?php

declare(strict_types=1);

namespace Earjon\Auth;

interface LoginAttemptStoreInterface
{
    public function failures(string $identifier): int;

    public function recordFailure(string $identifier, int $ttlSeconds, int $now): LoginAttemptState;

    public function clear(string $identifier): void;
}
