<?php

declare(strict_types=1);

namespace Earjon\Container;

use Closure;
use Earjon\Container\Exception\ContainerException;
use Earjon\Container\Exception\NotFoundException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

final class Container implements ContainerInterface
{
    /** @var array<string, array{concrete: Closure|string, shared: bool}> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var list<string> */
    private array $buildStack = [];

    /** @var list<string> */
    private array $bindingStack = [];

    public function bind(string $id, Closure|string|null $concrete = null): void
    {
        $this->setBinding($id, $concrete ?? $id, false);
    }

    public function singleton(string $id, Closure|string|null $concrete = null): void
    {
        $this->setBinding($id, $concrete ?? $id, true);
    }

    public function instance(string $id, object $instance): void
    {
        $this->assertValidId($id);
        unset($this->bindings[$id]);
        $this->instances[$id] = $instance;
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset($this->bindings[$id])) {
            $binding = $this->bindings[$id];
            $resolved = $this->resolveBinding($id, $binding['concrete'], []);

            if ($binding['shared']) {
                $this->instances[$id] = $resolved;
            }

            return $resolved;
        }

        if (!class_exists($id) || !(new ReflectionClass($id))->isInstantiable()) {
            throw new NotFoundException(sprintf('Service "%s" is not bound or instantiable.', $id));
        }

        return $this->build($id, []);
    }

    public function has(string $id): bool
    {
        if (array_key_exists($id, $this->instances) || isset($this->bindings[$id])) {
            return true;
        }

        if (!class_exists($id)) {
            return false;
        }

        return (new ReflectionClass($id))->isInstantiable();
    }

    public function make(string $id, array $parameters = []): mixed
    {
        if (isset($this->bindings[$id])) {
            return $this->resolveBinding($id, $this->bindings[$id]['concrete'], $parameters);
        }

        if (!class_exists($id) || !(new ReflectionClass($id))->isInstantiable()) {
            throw new NotFoundException(sprintf('Service "%s" is not bound or instantiable.', $id));
        }

        return $this->build($id, $parameters);
    }

    private function setBinding(string $id, Closure|string $concrete, bool $shared): void
    {
        $this->assertValidId($id);
        unset($this->instances[$id]);
        $this->bindings[$id] = [
            'concrete' => $concrete,
            'shared' => $shared,
        ];
    }

    private function assertValidId(string $id): void
    {
        if ($id === '') {
            throw new ContainerException('Service identifiers must not be empty.');
        }
    }

    /**
     * @param array<string|int, mixed> $parameters
     */
    private function resolve(Closure|string $concrete, array $parameters): mixed
    {
        if ($concrete instanceof Closure) {
            return $concrete($this);
        }

        return $this->build($concrete, $parameters);
    }

    /**
     * @param array<string|int, mixed> $parameters
     */
    private function resolveBinding(string $id, Closure|string $concrete, array $parameters): mixed
    {
        if (in_array($id, $this->bindingStack, true)) {
            $chain = implode(' -> ', [...$this->bindingStack, $id]);
            throw new ContainerException(sprintf('Circular binding detected: %s.', $chain));
        }

        $this->bindingStack[] = $id;
        try {
            return $this->resolve($concrete, $parameters);
        } finally {
            array_pop($this->bindingStack);
        }
    }

    /**
     * @param array<string|int, mixed> $parameters
     */
    private function build(string $class, array $parameters): object
    {
        if (in_array($class, $this->buildStack, true)) {
            $chain = implode(' -> ', [...$this->buildStack, $class]);
            throw new ContainerException(sprintf('Circular dependency detected: %s.', $chain));
        }

        $reflection = new ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new ContainerException(sprintf('Class "%s" is not instantiable.', $class));
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return $reflection->newInstance();
        }

        $this->buildStack[] = $class;
        try {
            $arguments = [];
            foreach ($constructor->getParameters() as $parameter) {
                $name = $parameter->getName();
                if (array_key_exists($name, $parameters)) {
                    $arguments[$name] = $parameters[$name];
                    continue;
                }

                $arguments[$name] = $this->resolveParameter($parameter);
            }

            return $reflection->newInstanceArgs($arguments);
        } finally {
            array_pop($this->buildStack);
        }
    }

    private function resolveParameter(ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            return $this->get($type->getName());
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        throw new ContainerException(sprintf(
            'Cannot resolve parameter $%s of %s; provide it to make() or define a default value.',
            $parameter->getName(),
            $parameter->getDeclaringClass()?->getName() ?? 'the callable'
        ));
    }
}
