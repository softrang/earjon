<?php

declare(strict_types=1);

namespace Earjon\Events;

use Closure;
use InvalidArgumentException;

final class EventDispatcher
{
    /**
     * @var array<class-string, list<array{
     *     listener: Closure(object): void,
     *     priority: int,
     *     sequence: int
     * }>>
     */
    private array $listeners = [];

    /** @var array<class-string, list<Closure(object): void>> */
    private array $resolvedListeners = [];

    private int $sequence = 0;

    /** @param class-string $eventType */
    public function listen(string $eventType, callable $listener, int $priority = 0): void
    {
        if (!class_exists($eventType) && !interface_exists($eventType)) {
            throw new InvalidArgumentException(sprintf('Event type "%s" must be a class or interface.', $eventType));
        }

        $this->listeners[$eventType][] = [
            'listener' => Closure::fromCallable($listener),
            'priority' => $priority,
            'sequence' => $this->sequence++,
        ];
        $this->resolvedListeners = [];
    }

    public function subscribe(EventSubscriberInterface $subscriber): void
    {
        $subscriber->subscribe($this);
    }

    public function dispatch(object $event): object
    {
        $eventClass = $event::class;
        if (!array_key_exists($eventClass, $this->resolvedListeners)) {
            $listeners = [];
            foreach ($this->listeners as $eventType => $registered) {
                if (is_a($event, $eventType)) {
                    array_push($listeners, ...$registered);
                }
            }
            usort(
                $listeners,
                static fn (array $left, array $right): int =>
                    ($right['priority'] <=> $left['priority'])
                    ?: ($left['sequence'] <=> $right['sequence'])
            );
            $this->resolvedListeners[$eventClass] = array_column($listeners, 'listener');
        }

        foreach ($this->resolvedListeners[$eventClass] as $listener) {
            $listener($event);
        }

        return $event;
    }
}
