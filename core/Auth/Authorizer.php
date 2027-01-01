<?php

declare(strict_types=1);

namespace Earjon\Auth;

use Earjon\Http\HttpException;
use InvalidArgumentException;

final class Authorizer
{
    /** @var array<string, callable(AuthenticatableInterface, mixed...): bool> */
    private array $abilities = [];
    private ?RolePermissionRegistry $permissions = null;
    /** @var array<string, PolicyInterface> */
    private array $policies = [];

    public function define(string $ability, callable $policy): self
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9._-]*$/D', $ability) !== 1) {
            throw new InvalidArgumentException('Authorization ability names must be valid identifiers.');
        }
        $this->abilities[$ability] = $policy;

        return $this;
    }

    public function policy(string $ability, PolicyInterface $policy): self
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9._-]*$/D', $ability) !== 1) {
            throw new InvalidArgumentException('Authorization ability names must be valid identifiers.');
        }
        $this->policies[$ability] = $policy;

        return $this;
    }

    public function permissions(RolePermissionRegistry $permissions): self
    {
        $this->permissions = $permissions;

        return $this;
    }

    public function gate(string $ability, callable $policy): self
    {
        return $this->define($ability, $policy);
    }

    public function allows(?AuthenticatableInterface $user, string $ability, mixed ...$arguments): bool
    {
        if ($user === null) {
            return false;
        }
        if (isset($this->policies[$ability])) {
            return $this->policies[$ability]->allows($user, $ability, ...$arguments);
        }
        if (isset($this->abilities[$ability])) {
            return (bool) ($this->abilities[$ability])($user, ...$arguments);
        }
        if ($this->permissions !== null) {
            return $this->permissions->allows($user, $ability);
        }

        return false;
    }

    public function authorize(?AuthenticatableInterface $user, string $ability, mixed ...$arguments): void
    {
        if (!$this->allows($user, $ability, ...$arguments)) {
            throw new HttpException('You are not allowed to perform this action.', 403, 'forbidden');
        }
    }
}
