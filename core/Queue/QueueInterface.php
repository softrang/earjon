<?php

declare(strict_types=1);

namespace Earjon\Queue;

interface QueueInterface
{
    public function push(JobInterface $job): void;

    public function pop(): ?JobInterface;

    public function size(): int;
}
