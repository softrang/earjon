<?php

declare(strict_types=1);

namespace Earjon\Plugin;

use Earjon\Application\ServiceProviderInterface;

interface PluginInterface extends ServiceProviderInterface
{
    public function name(): string;
}
