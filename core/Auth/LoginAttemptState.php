<?php

declare(strict_types=1);

namespace Earjon\Auth;

final readonly class LoginAttemptState
{
    public function __construct(
        public int $failures,
        public int $retryAt
    ) {
    }
}
