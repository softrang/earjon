<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Closure;
use Earjon\Container\ContainerInterface;
use Earjon\Http\Request;
use Earjon\Http\Response;
use InvalidArgumentException;
use LogicException;

final class RouteActionDispatcher
{
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    /**
     * @param Closure|array|string $action
     * @param array<string, string> $parameters
     */
    public function dispatch(Closure|array|string $action, Request $request, array $parameters): Response
    {
        $arguments = [$request, ...array_values($parameters)];

        if ($action instanceof Closure) {
            return $this->assertResponse($action(...$arguments));
        }

        if (is_string($action)) {
            $parts = explode('@', $action);
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                throw new InvalidArgumentException('Controller route strings must use "ClassName@method" syntax.');
            }
            [$controller, $method] = $parts;
            $controller = $this->container->get($controller);
        } elseif (array_is_list($action) && count($action) === 2 && is_string($action[1])) {
            [$controller, $method] = $action;
            if (is_string($controller)) {
                $controller = $this->container->get($controller);
            }
        } else {
            throw new InvalidArgumentException('Controller actions must be a closure, [controller, method], or "Class@method".');
        }

        if (!is_object($controller) || !is_string($method) || !is_callable([$controller, $method])) {
            throw new InvalidArgumentException('The controller action is not callable.');
        }

        return $this->assertResponse($controller->{$method}(...$arguments));
    }

    private function assertResponse(mixed $response): Response
    {
        if (!$response instanceof Response) {
            throw new LogicException('Route actions must return an EARJON Response.');
        }

        return $response;
    }
}
