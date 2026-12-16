<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Application\Application;
use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\Container;
use Earjon\Container\ContainerInterface;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testItRegistersAndBootsProvidersExactlyOnce(): void
    {
        $events = new ApplicationTestEvents();
        $provider = new ApplicationTestProvider($events);
        $application = new Application();

        $application->register($provider)->register($provider);
        $application->boot();
        $application->boot();

        self::assertSame(['register', 'boot'], $events->events);
        self::assertTrue($application->isBooted());
        self::assertSame($application, $application->container()->get(Application::class));
    }

    public function testItResolvesProviderClassesThroughTheContainer(): void
    {
        $events = new ApplicationTestEvents();
        $container = new Container();
        $container->instance(ApplicationTestEvents::class, $events);
        $application = new Application($container);

        $application->register(ApplicationTestProvider::class);
        $application->boot();

        self::assertSame(['register', 'boot'], $events->events);
        self::assertSame($container, $container->get(ContainerInterface::class));
    }

    public function testItRejectsProviderRegistrationAfterBoot(): void
    {
        $application = new Application();
        $application->boot();

        $this->expectException(LogicException::class);
        $application->register(new ApplicationTestProvider(new ApplicationTestEvents()));
    }

    public function testItDoesNotRepeatProvidersThatBootedBeforeAFailure(): void
    {
        $events = new ApplicationTestEvents();
        $first = new ApplicationTestProvider($events);
        $failing = new ApplicationTestFailingProvider($events);
        $application = new Application();
        $application->register($first)->register($failing);

        try {
            $application->boot();
            self::fail('The provider boot exception should propagate.');
        } catch (ApplicationTestBootException) {
            self::assertFalse($application->isBooted());
        }

        $failing->shouldFail = false;
        $application->boot();

        self::assertSame(
            ['register', 'register', 'boot', 'boot-failing', 'boot-failing'],
            $events->events
        );
        self::assertTrue($application->isBooted());
    }
}

final class ApplicationTestEvents
{
    /** @var list<string> */
    public array $events = [];
}

final class ApplicationTestProvider implements ServiceProviderInterface
{
    public function __construct(private readonly ApplicationTestEvents $events)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $this->events->events[] = 'register';
    }

    public function boot(ContainerInterface $container): void
    {
        $this->events->events[] = 'boot';
    }
}

final class ApplicationTestFailingProvider implements ServiceProviderInterface
{
    public bool $shouldFail = true;

    public function __construct(private readonly ApplicationTestEvents $events)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $this->events->events[] = 'register';
    }

    public function boot(ContainerInterface $container): void
    {
        $this->events->events[] = 'boot-failing';
        if ($this->shouldFail) {
            throw new ApplicationTestBootException();
        }
    }
}

final class ApplicationTestBootException extends \RuntimeException
{
}
