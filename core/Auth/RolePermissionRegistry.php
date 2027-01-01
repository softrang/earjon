<?php

declare(strict_types=1);

namespace Earjon\Auth;

use InvalidArgumentException;

final class RolePermissionRegistry
{
    /** @var array<string, list<string>> */
    private array $roles = [];

    public function role(string $role, string ...$permissions): self
    {
        $this->assertName($role, 'role');
        foreach ($permissions as $permission) {
            $this->assertName($permission, 'permission');
        }
        $this->roles[$role] = array_values(array_unique([
            ...($this->roles[$role] ?? []),
            ...$permissions,
        ]));

        return $this;
    }

    public function allows(AuthenticatableInterface $user, string $permission): bool
    {
        $this->assertName($permission, 'permission');
        foreach ($user->roles() as $role) {
            if (in_array('*', $this->roles[$role] ?? [], true)
                || in_array($permission, $this->roles[$role] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    private function assertName(string $name, string $type): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9._*-]*$/D', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid %s name.', $type));
        }
    }
}
