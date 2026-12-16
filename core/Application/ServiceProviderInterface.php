<?php

declare(strict_types=1);

namespace Earjon\Application;

use Earjon\Container\ContainerInterface;

interface ServiceProviderInterface
{
    public function register(ContainerInterface $container): void;

    public function boot(ContainerInterface $container): void;
}
