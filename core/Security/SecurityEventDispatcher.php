<?php

declare(strict_types=1);

namespace Earjon\Security;

use Closure;
use InvalidArgumentException;

final class SecurityEventDispatcher
{
    /** @var list<Closure(SecurityEvent): void> */
    private array $listeners = [];

    public function listen(callable $listener): void
    {
        $this->listeners[] = Closure::fromCallable($listener);
    }

    public function dispatch(string $type, string $identifier, array $context = []): SecurityEvent
    {
        if (!preg_match('/^[a-z][a-z0-9_.-]*$/D', $type) || $identifier === '') {
            throw new InvalidArgumentException('Security event type and identifier are invalid.');
        }
        $event = new SecurityEvent($type, $identifier, time(), $context);
        foreach ($this->listeners as $listener) {
            $listener($event);
        }

        return $event;
    }
}
