<?php

declare(strict_types=1);

namespace Earjon\Debug;

final class RequestProfiler
{
    /** @var list<RequestProfile> */
    private array $profiles = [];

    public function record(RequestProfile $profile): void
    {
        $this->profiles[] = $profile;
    }

    /** @return list<RequestProfile> */
    public function all(): array
    {
        return $this->profiles;
    }

    public function clear(): void
    {
        $this->profiles = [];
    }
}
