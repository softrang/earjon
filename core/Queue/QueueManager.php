<?php

declare(strict_types=1);

namespace Earjon\Queue;

use InvalidArgumentException;

final class QueueManager
{
    public function __construct(private readonly QueueInterface $queue)
    {
    }

    public function dispatch(JobInterface $job): void
    {
        $this->queue->push($job);
    }

    public function runNext(): bool
    {
        $job = $this->queue->pop();
        if ($job === null) {
            return false;
        }

        $job->handle();

        return true;
    }

    public function work(int $maxJobs = PHP_INT_MAX): int
    {
        if ($maxJobs < 1) {
            throw new InvalidArgumentException('The queue work limit must be positive.');
        }

        $processed = 0;
        while ($processed < $maxJobs && $this->runNext()) {
            $processed++;
        }

        return $processed;
    }

    public function pending(): int
    {
        return $this->queue->size();
    }
}
