<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;
use RuntimeException;

final class PasswordHasher
{
    /** @param array<string, int> $options */
    public function __construct(
        private readonly string|int|null $algorithm = null,
        private readonly array $options = []
    ) {
        if ($algorithm !== null && !in_array($algorithm, [PASSWORD_DEFAULT, PASSWORD_BCRYPT, PASSWORD_ARGON2I, PASSWORD_ARGON2ID], true)) {
            throw new InvalidArgumentException('The password hashing algorithm is not supported.');
        }
    }

    public function hash(string $password): string
    {
        if ($password === '') {
            throw new InvalidArgumentException('Passwords must not be empty.');
        }

        $hash = password_hash($password, $this->algorithm ?? PASSWORD_DEFAULT, $this->options);
        if (!is_string($hash)) {
            throw new RuntimeException('The password could not be hashed.');
        }

        return $hash;
    }

    public function verify(string $password, string $hash): bool
    {
        if ($password === '' || $hash === '') {
            return false;
        }

        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm ?? PASSWORD_DEFAULT, $this->options);
    }
}
