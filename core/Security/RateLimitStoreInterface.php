<?php

declare(strict_types=1);

namespace Earjon\Security;

interface RateLimitStoreInterface
{
    public function hit(string $key, int $windowSeconds, int $now): RateLimitState;
}
