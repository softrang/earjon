<?php

declare(strict_types=1);

namespace Earjon\Queue;

final class InMemoryFailedJobStore implements FailedJobStoreInterface
{
    /** @var list<FailedJobRecord> */
    private array $records = [];

    public function record(FailedJobRecord $record): void
    {
        $this->records[] = $record;
    }

    public function all(): array
    {
        return $this->records;
    }

    public function clear(): void
    {
        $this->records = [];
    }
}
