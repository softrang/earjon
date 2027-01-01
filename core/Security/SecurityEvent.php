<?php

declare(strict_types=1);

namespace Earjon\Security;

final readonly class SecurityEvent
{
    public function __construct(
        public string $type,
        public string $identifier,
        public int $timestamp,
        public array $context = []
    ) {
    }
}
