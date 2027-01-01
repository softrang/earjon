<?php

declare(strict_types=1);

namespace Earjon\Auth;

final readonly class ApiTokenRecord implements ApiTokenInterface
{
    public function __construct(
        private string $hash,
        private array $abilities,
        private AuthenticatableInterface $user
    ) {
    }

    public function hash(): string
    {
        return $this->hash;
    }

    public function abilities(): array
    {
        return $this->abilities;
    }

    public function user(): AuthenticatableInterface
    {
        return $this->user;
    }
}
