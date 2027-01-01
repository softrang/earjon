<?php

declare(strict_types=1);

namespace Earjon\Events;

interface EventSubscriberInterface
{
    public function subscribe(EventDispatcher $dispatcher): void;
}
