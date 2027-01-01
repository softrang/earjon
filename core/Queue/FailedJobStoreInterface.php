<?php

declare(strict_types=1);

namespace Earjon\Queue;

interface FailedJobStoreInterface
{
    public function record(FailedJobRecord $record): void;

    /** @return list<FailedJobRecord> */
    public function all(): array;

    public function clear(): void;
}
