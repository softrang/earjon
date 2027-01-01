<?php

declare(strict_types=1);

namespace Earjon\Auth;

interface SecurityTokenStoreInterface
{
    public function put(string $identifier, string $purpose, string $hash, int $expiresAt): void;

    public function verify(string $identifier, string $purpose, string $hash, int $now): bool;

    public function delete(string $identifier, string $purpose): void;
}
