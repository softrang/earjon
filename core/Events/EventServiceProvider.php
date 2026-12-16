<?php

declare(strict_types=1);

namespace Earjon\Events;

use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class EventServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(EventDispatcher::class, EventDispatcher::class);
    }

    public function boot(ContainerInterface $container): void
    {
        // The dispatcher requires no startup work.
    }
}
