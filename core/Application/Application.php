<?php

declare(strict_types=1);

namespace Earjon\Application;

use Earjon\Container\Container;
use Earjon\Container\ContainerInterface;
use InvalidArgumentException;
use LogicException;

final class Application
{
    /** @var array<class-string<ServiceProviderInterface>, ServiceProviderInterface> */
    private array $providers = [];

    /** @var array<class-string<ServiceProviderInterface>, true> */
    private array $bootedProviders = [];

    private bool $booting = false;
    private bool $booted = false;
    private bool $terminated = false;

    /** @var list<callable(): void> */
    private array $terminatingCallbacks = [];

    public function __construct(?ContainerInterface $container = null)
    {
        $this->container = $container ?? new Container();

        if (!$this->container->has(ContainerInterface::class)) {
            $this->container->instance(ContainerInterface::class, $this->container);
        }
        $this->container->instance(self::class, $this);
        $configuration = $this->container->has(ConfigurationRepository::class)
            ? $this->container->get(ConfigurationRepository::class)
            : null;
        $this->container->instance(
            ConfigurationRepository::class,
            $configuration instanceof ConfigurationRepository
                ? $configuration
                : new ConfigurationRepository()
        );
    }

    private readonly ContainerInterface $container;

    public function container(): ContainerInterface
    {
        return $this->container;
    }

    /**
     * @param ServiceProviderInterface|class-string<ServiceProviderInterface> $provider
     */
    public function register(ServiceProviderInterface|string $provider): self
    {
        if ($this->booting || $this->booted) {
            throw new LogicException('Service providers must be registered before the application boots.');
        }

        if (is_string($provider)) {
            $resolved = $this->container->get($provider);
            if (!$resolved instanceof ServiceProviderInterface) {
                throw new InvalidArgumentException(sprintf(
                    'Provider "%s" must implement %s.',
                    $provider,
                    ServiceProviderInterface::class
                ));
            }
            $provider = $resolved;
        }

        $providerClass = $provider::class;
        if (isset($this->providers[$providerClass])) {
            return $this;
        }

        $provider->register($this->container);
        $this->providers[$providerClass] = $provider;

        return $this;
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        if ($this->booting) {
            throw new LogicException('The application is already booting.');
        }

        $this->booting = true;
        try {
            foreach ($this->providers as $providerClass => $provider) {
                if (isset($this->bootedProviders[$providerClass])) {
                    continue;
                }

                $provider->boot($this->container);
                $this->bootedProviders[$providerClass] = true;
            }

            $this->booted = true;
        } finally {
            $this->booting = false;
        }
    }

    public function isBooted(): bool
    {
        return $this->booted;
    }

    public function configuration(): ConfigurationRepository
    {
        $configuration = $this->container->get(ConfigurationRepository::class);
        if (!$configuration instanceof ConfigurationRepository) {
            throw new LogicException('The configuration repository is not configured correctly.');
        }

        return $configuration;
    }

    public function terminating(callable $callback): self
    {
        $this->terminatingCallbacks[] = \Closure::fromCallable($callback);

        return $this;
    }

    public function terminate(): void
    {
        if ($this->terminated) {
            return;
        }

        $this->terminated = true;
        foreach ($this->terminatingCallbacks as $callback) {
            $callback();
        }
    }
}
