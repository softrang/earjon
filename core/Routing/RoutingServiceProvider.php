<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class RoutingServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            Router::class,
            static fn (ContainerInterface $container): Router => new Router($container)
        );
    }

    public function boot(ContainerInterface $container): void
    {
    }
}
