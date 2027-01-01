<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;

final class InMemoryLoginAttemptStore implements LoginAttemptStoreInterface
{
    /** @var array<string, array{failures: int, retry_at: int}> */
    private array $attempts = [];

    public function failures(string $identifier): int
    {
        $identifier = $this->normalizeIdentifier($identifier);
        $attempt = $this->attempts[$identifier] ?? null;
        if ($attempt === null) {
            return 0;
        }
        if ($attempt['retry_at'] <= time()) {
            unset($this->attempts[$identifier]);
            return 0;
        }

        return $attempt['failures'];
    }

    public function recordFailure(string $identifier, int $ttlSeconds, int $now): LoginAttemptState
    {
        $identifier = $this->normalizeIdentifier($identifier);
        if ($ttlSeconds < 1 || $now < 0) {
            throw new InvalidArgumentException('Login attempt windows must be positive and timestamps valid.');
        }

        $attempt = $this->attempts[$identifier] ?? null;
        if ($attempt === null || $attempt['retry_at'] <= $now) {
            $failures = 1;
        } else {
            $failures = $attempt['failures'] + 1;
        }
        $retryAt = $now + $ttlSeconds;
        $this->attempts[$identifier] = [
            'failures' => $failures,
            'retry_at' => $retryAt,
        ];

        return new LoginAttemptState($failures, $retryAt);
    }

    public function clear(string $identifier): void
    {
        unset($this->attempts[$this->normalizeIdentifier($identifier)]);
    }

    private function normalizeIdentifier(string $identifier): string
    {
        if ($identifier === '') {
            throw new InvalidArgumentException('Login attempt identifiers must not be empty.');
        }

        return hash('sha256', strtolower(trim($identifier)));
    }
}
