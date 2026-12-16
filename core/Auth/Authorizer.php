<?php

declare(strict_types=1);

namespace Earjon\Auth;

use Earjon\Http\HttpException;
use InvalidArgumentException;

final class Authorizer
{
    /** @var array<string, callable(AuthenticatableInterface, mixed...): bool> */
    private array $abilities = [];

    public function define(string $ability, callable $policy): self
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9._-]*$/D', $ability) !== 1) {
            throw new InvalidArgumentException('Authorization ability names must be valid identifiers.');
        }
        $this->abilities[$ability] = $policy;

        return $this;
    }

    public function allows(?AuthenticatableInterface $user, string $ability, mixed ...$arguments): bool
    {
        if ($user === null || !isset($this->abilities[$ability])) {
            return false;
        }

        return (bool) ($this->abilities[$ability])($user, ...$arguments);
    }

    public function authorize(?AuthenticatableInterface $user, string $ability, mixed ...$arguments): void
    {
        if (!$this->allows($user, $ability, ...$arguments)) {
            throw new HttpException('You are not allowed to perform this action.', 403, 'forbidden');
        }
    }
}
