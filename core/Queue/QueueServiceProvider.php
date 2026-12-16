<?php

declare(strict_types=1);

namespace Earjon\Queue;

use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class QueueServiceProvider implements ServiceProviderInterface
{
    public function __construct(private readonly ?QueueInterface $queue = null)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            QueueInterface::class,
            fn (): QueueInterface => $this->queue ?? new InMemoryQueue()
        );
        $container->singleton(
            QueueManager::class,
            static fn (ContainerInterface $container): QueueManager =>
                new QueueManager($container->get(QueueInterface::class))
        );
    }

    public function boot(ContainerInterface $container): void
    {
        // Queue adapters are resolved lazily; no boot work is required.
    }
}
