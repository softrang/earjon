<?php

declare(strict_types=1);

namespace Earjon\Queue;

interface JobInterface
{
    public function handle(): void;
}
