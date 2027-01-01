<?php

declare(strict_types=1);

namespace Earjon\Queue;

interface RetryableJobInterface extends JobInterface
{
    public function maxAttempts(): int;

    public function retryDelaySeconds(): int;

    public function timeoutSeconds(): ?int;
}
