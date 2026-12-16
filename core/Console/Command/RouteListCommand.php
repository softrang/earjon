<?php

declare(strict_types=1);

namespace Earjon\Console\Command;

use Closure;
use Earjon\Console\CommandInput;
use Earjon\Console\CommandInterface;
use Earjon\Console\OutputInterface;
use Earjon\Console\ProjectContext;
use Earjon\Routing\Route;
use Earjon\Routing\Router;
use InvalidArgumentException;

final class RouteListCommand implements CommandInterface
{
    public function __construct(private readonly ProjectContext $project)
    {
    }

    public function name(): string
    {
        return 'route:list';
    }

    public function description(): string
    {
        return 'List routes registered by the project bootstrap.';
    }

    public function execute(CommandInput $input, OutputInterface $output): int
    {
        $input->assertOnlyOptions([]);
        if ($input->argumentCount() !== 0) {
            throw new InvalidArgumentException('route:list does not accept positional arguments.');
        }
        $router = $this->project->application()->container()->get(Router::class);
        if (!$router instanceof Router) {
            throw new InvalidArgumentException('The project container did not provide a Router.');
        }

        $output->writeln(sprintf("%-24s %-40s %s", 'METHOD', 'URI', 'HANDLER'));
        foreach ($router->routes() as $route) {
            $output->writeln(sprintf(
                "%-24s %-40s %s",
                implode('|', $route->methods()),
                $route->path(),
                $this->handlerName($route)
            ));
        }

        return 0;
    }

    private function handlerName(Route $route): string
    {
        $handler = $route->handler();
        if ($handler instanceof Closure) {
            return 'Closure';
        }
        if (is_array($handler)) {
            return implode('::', array_map(
                static fn (mixed $part): string => is_object($part) ? $part::class : (string) $part,
                $handler
            ));
        }

        return $handler;
    }
}
