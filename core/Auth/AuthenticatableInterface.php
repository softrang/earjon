<?php

declare(strict_types=1);

namespace Earjon\Auth;

interface AuthenticatableInterface
{
    public function identifier(): string;

    public function passwordHash(): string;

    /** @return list<string> */
    public function roles(): array;
}
