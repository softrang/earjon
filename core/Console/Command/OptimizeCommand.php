<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Cache\CacheManager;
use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProjectContext;
use Earjon\Routing\Router;
use InvalidArgumentException;
use RuntimeException;

final class OptimizeCommand implements CommandInterface
{
    public function __construct(private readonly ProjectContext $project)
    {
    }

    public function name(): string
    {
        return 'optimize';
    }

    public function description(): string
    {
        return 'Validate the project bootstrap and clear framework caches.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions(['no-cache']);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('optimize does not accept positional arguments.');
        }
        $application = $this->project->application();
        $application->container()->get(Router::class);

        if (!$input->hasOption('no-cache')) {
            $cache = $application->container()->get(CacheManager::class);
            if (!$cache instanceof CacheManager) {
                throw new RuntimeException('The project container did not provide a CacheManager.');
            }
            $cache->clear();
        }
        $output->writeln('Application optimized.');

        return 0;
    }
}
