<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;

final class InMemorySecurityTokenStore implements SecurityTokenStoreInterface
{
    /** @var array<string, array{hash: string, expires_at: int}> */
    private array $tokens = [];

    public function put(string $identifier, string $purpose, string $hash, int $expiresAt): void
    {
        $this->validate($identifier, $purpose, $hash);
        $this->tokens[$this->key($identifier, $purpose)] = [
            'hash' => $hash,
            'expires_at' => $expiresAt,
        ];
    }

    public function verify(string $identifier, string $purpose, string $hash, int $now): bool
    {
        $this->validate($identifier, $purpose, $hash);
        $token = $this->tokens[$this->key($identifier, $purpose)] ?? null;
        if ($token === null || $token['expires_at'] < $now) {
            return false;
        }

        return hash_equals($token['hash'], $hash);
    }

    public function delete(string $identifier, string $purpose): void
    {
        unset($this->tokens[$this->key($identifier, $purpose)]);
    }

    private function validate(string $identifier, string $purpose, string $hash): void
    {
        if ($identifier === '' || preg_match('/^[a-z][a-z0-9_-]*$/D', $purpose) !== 1
            || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            throw new InvalidArgumentException('Security token data is invalid.');
        }
    }

    private function key(string $identifier, string $purpose): string
    {
        return hash('sha256', $identifier) . ':' . $purpose;
    }
}
