<?php

declare(strict_types=1);

namespace Earjon\Security;

final readonly class RateLimitState
{
    public function __construct(
        public int $count,
        public int $resetAt
    ) {
    }
}
