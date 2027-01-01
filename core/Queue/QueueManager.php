<?php

declare(strict_types=1);

namespace Earjon\Queue;

use InvalidArgumentException;
use Throwable;

final class QueueManager
{
    /** @var array<int, int> */
    private array $attempts = [];

    public function __construct(
        private readonly QueueInterface $queue,
        private readonly ?FailedJobStoreInterface $failedJobs = null
    )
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
        $id = spl_object_id($job);
        $this->attempts[$id] = ($this->attempts[$id] ?? 0) + 1;
        try {
            $job->handle();
            unset($this->attempts[$id]);
        } catch (Throwable $exception) {
            $attempt = $this->attempts[$id];
            if ($job instanceof RetryableJobInterface
                && $attempt < $job->maxAttempts()
                && $this->queue instanceof InMemoryQueue) {
                $this->queue->pushAt(
                    $job,
                    time() + $job->retryDelaySeconds(),
                    $job instanceof PrioritizedJobInterface ? $job->priority() : 0
                );
                return true;
            }
            unset($this->attempts[$id]);
            $this->failedJobs?->record(new FailedJobRecord(
                $job,
                $exception,
                time(),
                $attempt
            ));
            throw $exception;
        }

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
