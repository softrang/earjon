<?php

declare(strict_types=1);

namespace Earjon\Console;

use Earjon\Console\Command\CacheClearCommand;
use Earjon\Console\Command\MakeCommand;
use Earjon\Console\Command\MigrateCommand;
use Earjon\Console\Command\MigrateRollbackCommand;
use Earjon\Console\Command\MigrateStatusCommand;
use Earjon\Console\Command\OptimizeCommand;
use Earjon\Console\Command\NewProjectCommand;
use Earjon\Console\Command\RouteListCommand;
use Earjon\Console\Command\SeedCommand;
use Earjon\Console\Command\ServeCommand;
use Earjon\Console\Command\TestCommand;

final class ConsoleKernelFactory
{
    public static function create(ProjectContext $project, string $serverRouter): ConsoleKernel
    {
        $kernel = new ConsoleKernel();
        $kernel->register(new NewProjectCommand());
        foreach (['controller', 'model', 'middleware', 'component', 'migration', 'plugin', 'service', 'provider', 'resource'] as $type) {
            $kernel->register(new MakeCommand($type, $project->root()));
        }
        $kernel->register(new ServeCommand($project, $serverRouter));
        $kernel->register(new RouteListCommand($project));
        $kernel->register(new MigrateCommand($project));
        $kernel->register(new MigrateRollbackCommand($project));
        $kernel->register(new MigrateStatusCommand($project));
        $kernel->register(new OptimizeCommand($project));
        $kernel->register(new SeedCommand($project));
        $kernel->register(new CacheClearCommand($project));
        $kernel->register(new TestCommand($project));

        return $kernel;
    }
}
