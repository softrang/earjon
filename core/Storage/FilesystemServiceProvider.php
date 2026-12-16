<?php

declare(strict_types=1);

namespace Earjon\Storage;

use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class FilesystemServiceProvider implements ServiceProviderInterface
{
    public function __construct(private readonly string $root)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(LocalFilesystem::class, fn (): LocalFilesystem => new LocalFilesystem($this->root));
        $container->singleton(
            FilesystemInterface::class,
            static fn (ContainerInterface $container): FilesystemInterface =>
                $container->get(LocalFilesystem::class)
        );
    }

    public function boot(ContainerInterface $container): void
    {
        // The filesystem adapter is resolved lazily.
    }
}
