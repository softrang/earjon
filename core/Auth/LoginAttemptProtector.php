<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;

final class LoginAttemptProtector
{
    public function __construct(
        private readonly LoginAttemptStoreInterface $store,
        private readonly int $maxFailures = 5,
        private readonly int $windowSeconds = 900
    ) {
        if ($maxFailures < 1 || $windowSeconds < 1) {
            throw new InvalidArgumentException('Login protection limits and windows must be positive.');
        }
    }

    public function isLocked(string $identifier): bool
    {
        return $this->store->failures($identifier) >= $this->maxFailures;
    }

    public function recordFailure(string $identifier): LoginAttemptState
    {
        return $this->store->recordFailure($identifier, $this->windowSeconds, time());
    }

    public function clear(string $identifier): void
    {
        $this->store->clear($identifier);
    }

    public function remainingAttempts(string $identifier): int
    {
        return max(0, $this->maxFailures - $this->store->failures($identifier));
    }
}
