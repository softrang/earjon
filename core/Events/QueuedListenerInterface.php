<?php

declare(strict_types=1);

namespace Earjon\Events;

use Earjon\Queue\JobInterface;

interface QueuedListenerInterface
{
    public function shouldQueue(object $event): bool;

    public function toJob(object $event): JobInterface;
}
