<?php

declare(strict_types=1);

namespace Earjon\Auth;

interface ApiTokenInterface
{
    public function hash(): string;

    public function abilities(): array;

    public function user(): AuthenticatableInterface;
}
