<?php

declare(strict_types=1);

namespace Earjon\Queue;

interface PrioritizedJobInterface extends JobInterface
{
    public function priority(): int;
}
