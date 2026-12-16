<?php

declare(strict_types=1);

namespace Earjon\Plugin;

use Earjon\Application\Application;
use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class PluginServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            PluginManager::class,
            static fn (ContainerInterface $container): PluginManager =>
                new PluginManager($container->get(Application::class))
        );
    }

    public function boot(ContainerInterface $container): void
    {
        // Plugins register through the manager before the application boots.
    }
}
