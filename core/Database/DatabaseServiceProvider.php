<?php

declare(strict_types=1);

namespace Earjon\Database;

use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class DatabaseServiceProvider implements ServiceProviderInterface
{
    /**
     * @param array<string, array<string, mixed>> $connections
     */
    public function __construct(
        private readonly array $connections = [],
        private readonly ?string $defaultConnection = null
    ) {
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            ConnectionManager::class,
            fn (ContainerInterface $container): ConnectionManager => new ConnectionManager(
                $this->connections,
                $this->defaultConnection
            )
        );
    }

    public function boot(ContainerInterface $container): void
    {
        // Connections stay lazy and are opened only when requested.
    }
}
