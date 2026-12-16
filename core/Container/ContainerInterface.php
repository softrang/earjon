<?php

declare(strict_types=1);

namespace Earjon\Container;

use Closure;
use Psr\Container\ContainerInterface as PsrContainerInterface;

interface ContainerInterface extends PsrContainerInterface
{
    public function bind(string $id, Closure|string|null $concrete = null): void;

    public function singleton(string $id, Closure|string|null $concrete = null): void;

    public function instance(string $id, object $instance): void;

    public function make(string $id, array $parameters = []): mixed;
}
