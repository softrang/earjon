<?php

declare(strict_types=1);

namespace Earjon\Cache;

use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;
use InvalidArgumentException;

final class CacheServiceProvider implements ServiceProviderInterface
{
    /** @param array<string, CacheStoreInterface> $stores */
    public function __construct(
        private readonly array $stores,
        private readonly string $defaultStore = 'default'
    ) {
        if (!isset($stores[$defaultStore])) {
            throw new InvalidArgumentException('The default cache store must be configured.');
        }
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            CacheManager::class,
            fn (): CacheManager => new CacheManager($this->stores, $this->defaultStore)
        );
        $container->singleton(
            CacheStoreInterface::class,
            static fn (ContainerInterface $container): CacheStoreInterface =>
                $container->get(CacheManager::class)->store()
        );
    }

    public function boot(ContainerInterface $container): void
    {
        // Cache stores are resolved lazily; no boot work is required.
    }
}
