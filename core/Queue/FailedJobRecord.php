<?php

declare(strict_types=1);

namespace Earjon\Queue;

use Throwable;

final readonly class FailedJobRecord
{
    public function __construct(
        public JobInterface $job,
        public Throwable $exception,
        public int $failedAt,
        public int $attempts
    ) {
    }
}
