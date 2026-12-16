<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Container\Container;
use Earjon\Container\ContainerInterface;
use Earjon\Container\Exception\ContainerException;
use Earjon\Container\Exception\NotFoundException;
use PHPUnit\Framework\TestCase;

final class ContainerTest extends TestCase
{
    public function testItResolvesBindingsAndCachesSingletons(): void
    {
        $container = new Container();
        $factoryCalls = 0;
        $container->singleton('shared', static function (ContainerInterface $container) use (&$factoryCalls): object {
            $factoryCalls++;

            return new \stdClass();
        });
        $container->bind('transient', static fn (): object => new \stdClass());

        self::assertSame($container->get('shared'), $container->get('shared'));
        self::assertSame(1, $factoryCalls);
        self::assertNotSame($container->get('transient'), $container->get('transient'));
    }

    public function testItAutowiresDependenciesAndAcceptsRuntimeParameters(): void
    {
        $container = new Container();
        $service = $container->make(ContainerTestConsumer::class, ['name' => 'EARJON']);

        self::assertInstanceOf(ContainerTestDependency::class, $service->dependency);
        self::assertSame('EARJON', $service->name);
    }

    public function testItRejectsUnresolvableAndMissingServices(): void
    {
        $container = new Container();

        $this->expectException(ContainerException::class);
        $container->get(ContainerTestUnresolvable::class);
    }

    public function testItThrowsNotFoundForUnknownServices(): void
    {
        $this->expectException(NotFoundException::class);
        (new Container())->get('earjon.missing');
    }

    public function testItCachesNullSingletonResults(): void
    {
        $container = new Container();
        $factoryCalls = 0;
        $container->singleton('nullable', static function () use (&$factoryCalls): mixed {
            $factoryCalls++;

            return null;
        });

        self::assertNull($container->get('nullable'));
        self::assertNull($container->get('nullable'));
        self::assertSame(1, $factoryCalls);
        self::assertTrue($container->has('nullable'));
    }

    public function testItDetectsCircularDependencies(): void
    {
        $this->expectExceptionMessage('Circular dependency detected');
        (new Container())->get(ContainerTestCircularA::class);
    }

    public function testItDetectsRecursiveFactories(): void
    {
        $container = new Container();
        $container->bind('recursive', static fn (ContainerInterface $container): mixed => $container->get('recursive'));

        $this->expectExceptionMessage('Circular binding detected');
        $container->get('recursive');
    }
}

final class ContainerTestDependency
{
}

final class ContainerTestConsumer
{
    public function __construct(
        public readonly ContainerTestDependency $dependency,
        public readonly string $name = 'default'
    ) {
    }
}

final class ContainerTestUnresolvable
{
    public function __construct(public readonly string $required)
    {
    }
}

final class ContainerTestCircularA
{
    public function __construct(ContainerTestCircularB $dependency)
    {
    }
}

final class ContainerTestCircularB
{
    public function __construct(ContainerTestCircularA $dependency)
    {
    }
}
