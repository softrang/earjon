<?php

declare(strict_types=1);

namespace Earjon\Auth;

interface PolicyInterface
{
    public function allows(AuthenticatableInterface $user, string $ability, mixed ...$arguments): bool;
}
