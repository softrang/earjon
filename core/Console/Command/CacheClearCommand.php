<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Earjon\Cache\CacheManager;
use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProjectContext;
use InvalidArgumentException;

final class CacheClearCommand implements CommandInterface
{
    public function __construct(private readonly ProjectContext $project)
    {
    }

    public function name(): string
    {
        return 'cache:clear';
    }

    public function description(): string
    {
        return 'Clear the configured default cache store.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('cache:clear does not accept positional arguments.');
        }
        $cache = $this->project->application()->container()->get(CacheManager::class);
        if (!$cache instanceof CacheManager) {
            throw new InvalidArgumentException('The project container did not provide a CacheManager.');
        }
        $cache->clear();
        $output->writeln('Cache cleared.');

        return 0;
    }
}
