<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;
use RuntimeException;

final class ApiTokenManager
{
    /** @var array<string, ApiTokenInterface> */
    private array $tokens = [];

    public function issue(AuthenticatableInterface $user, array $abilities = [], ?string $name = null): string
    {
        foreach ($abilities as $ability) {
            if (!is_string($ability) || preg_match('/^[A-Za-z][A-Za-z0-9._*-]*$/D', $ability) !== 1) {
                throw new InvalidArgumentException('API token abilities must be valid identifiers.');
            }
        }
        try {
            $token = bin2hex(random_bytes(32));
        } catch (\Throwable $exception) {
            throw new RuntimeException('An API token could not be generated.', 0, $exception);
        }
        $hash = hash('sha256', $token);
        $this->tokens[$hash] = new ApiTokenRecord($hash, array_values(array_unique($abilities)), $user);

        return $token;
    }

    public function find(string $token): ?ApiTokenInterface
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }

        return $this->tokens[hash('sha256', $token)] ?? null;
    }

    public function revoke(string $token): bool
    {
        $record = $this->find($token);
        if ($record === null) {
            return false;
        }
        unset($this->tokens[$record->hash()]);

        return true;
    }
}
