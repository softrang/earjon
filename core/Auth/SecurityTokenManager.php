<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;
use RuntimeException;

final class SecurityTokenManager
{
    public function __construct(
        private readonly SecurityTokenStoreInterface $store,
        private readonly int $ttlSeconds = 3600
    ) {
        if ($ttlSeconds < 1) {
            throw new InvalidArgumentException('Security token TTL must be positive.');
        }
    }

    public function issue(string $identifier, string $purpose): string
    {
        $this->validateIdentifierAndPurpose($identifier, $purpose);
        try {
            $token = bin2hex(random_bytes(32));
        } catch (\Throwable $exception) {
            throw new RuntimeException('A security token could not be generated.', 0, $exception);
        }
        $this->store->put(
            $identifier,
            $purpose,
            hash('sha256', $token),
            time() + $this->ttlSeconds
        );

        return $token;
    }

    public function verify(string $identifier, string $purpose, string $token): bool
    {
        $this->validateIdentifierAndPurpose($identifier, $purpose);
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return false;
        }

        return $this->store->verify(
            $identifier,
            $purpose,
            hash('sha256', $token),
            time()
        );
    }

    public function consume(string $identifier, string $purpose, string $token): bool
    {
        if (!$this->verify($identifier, $purpose, $token)) {
            return false;
        }
        $this->store->delete($identifier, $purpose);

        return true;
    }

    private function validateIdentifierAndPurpose(string $identifier, string $purpose): void
    {
        if ($identifier === '' || preg_match('/^[a-z][a-z0-9_-]*$/D', $purpose) !== 1) {
            throw new InvalidArgumentException('Security token identifier and purpose are invalid.');
        }
    }
}
