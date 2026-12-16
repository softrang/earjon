<?php

declare(strict_types=1);

namespace Earjon\Plugin;

use Earjon\Container\ContainerInterface;

abstract class AbstractPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
    }

    public function boot(ContainerInterface $container): void
    {
    }
}
