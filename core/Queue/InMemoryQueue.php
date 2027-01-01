<?php

declare(strict_types=1);

namespace Earjon\Queue;

final class InMemoryQueue implements QueueInterface
{
    /** @var list<array{job: JobInterface, available_at: int, priority: int, attempts: int}> */
    private array $jobs = [];

    public function __construct()
    {
    }

    public function push(JobInterface $job): void
    {
        $this->pushAt($job, time(), 0);
    }

    public function pushAt(JobInterface $job, int $availableAt, int $priority = 0): void
    {
        $this->jobs[] = [
            'job' => $job,
            'available_at' => max(0, $availableAt),
            'priority' => $priority,
            'attempts' => 0,
        ];
    }

    public function pop(): ?JobInterface
    {
        $now = time();
        $available = array_values(array_filter(
            $this->jobs,
            static fn (array $entry): bool => $entry['available_at'] <= $now
        ));
        if ($available === []) {
            return null;
        }
        usort($available, static fn (array $left, array $right): int =>
            $right['priority'] <=> $left['priority']
        );
        $entry = $available[0];
        foreach ($this->jobs as $index => $candidate) {
            if ($candidate === $entry) {
                unset($this->jobs[$index]);
                break;
            }
        }
        $this->jobs = array_values($this->jobs);

        return $entry['job'];
    }

    public function size(): int
    {
        return count($this->jobs);
    }
}
