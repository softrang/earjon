<?php

declare(strict_types=1);

namespace Earjon\Queue;

use SplQueue;

final class InMemoryQueue implements QueueInterface
{
    /** @var SplQueue<JobInterface> */
    private SplQueue $jobs;

    public function __construct()
    {
        $this->jobs = new SplQueue();
    }

    public function push(JobInterface $job): void
    {
        $this->jobs->enqueue($job);
    }

    public function pop(): ?JobInterface
    {
        return $this->jobs->isEmpty() ? null : $this->jobs->dequeue();
    }

    public function size(): int
    {
        return $this->jobs->count();
    }
}
