<?php

declare(strict_types=1);

namespace Earjon\Auth;

interface UserProviderInterface
{
    public function findByIdentifier(string $identifier): ?AuthenticatableInterface;
}
