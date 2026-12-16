<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Closure;
use Earjon\Container\ContainerInterface;
use Earjon\Http\Request;
use Earjon\Http\Response;
use InvalidArgumentException;

final class Router
{
    private const ANY_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];

    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, list<Route>> */
    private array $staticRoutes = [];

    /** @var list<Route> */
    private array $dynamicRoutes = [];

    /** @var array<string, list<Route>> */
    private array $routesBySignature = [];

    /** @var array<int, int> */
    private array $routeOrder = [];

    private int $nextRouteOrder = 0;

    /** @var list<MiddlewareInterface|string> */
    private array $middleware = [];

    /** @var list<string> */
    private array $prefixes = [];

    /** @var list<list<MiddlewareInterface|string>> */
    private array $groupMiddleware = [];

    private readonly RouteActionDispatcher $actions;

    public function __construct(private readonly ContainerInterface $container)
    {
        $this->actions = new RouteActionDispatcher($container);
    }

    public function get(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['GET'], $path, $handler);
    }

    public function head(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['HEAD'], $path, $handler);
    }

    public function post(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['POST'], $path, $handler);
    }

    public function put(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['PUT'], $path, $handler);
    }

    public function patch(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['PATCH'], $path, $handler);
    }

    public function delete(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['DELETE'], $path, $handler);
    }

    public function options(string $path, Closure|array|string $handler): Route
    {
        return $this->add(['OPTIONS'], $path, $handler);
    }

    public function any(string $path, Closure|array|string $handler): Route
    {
        return $this->add(self::ANY_METHODS, $path, $handler);
    }

    /**
     * Register the standard JSON resource actions on a controller.
     *
     * @param class-string $controller
     * @return list<Route>
     */
    public function apiResource(string $path, string $controller, string $parameter = 'id'): array
    {
        if ($controller === '' || str_contains($controller, '@')) {
            throw new InvalidArgumentException('API resource controllers must be class names.');
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $parameter) !== 1) {
            throw new InvalidArgumentException('API resource parameters must be valid identifiers.');
        }

        $basePath = Route::normalizePath($path);
        $memberPath = $basePath === '/'
            ? '/{' . $parameter . '}'
            : $basePath . '/{' . $parameter . '}';

        return [
            $this->get($basePath, $controller . '@index'),
            $this->post($basePath, $controller . '@store'),
            $this->get($memberPath, $controller . '@show'),
            $this->put($memberPath, $controller . '@update'),
            $this->patch($memberPath, $controller . '@update'),
            $this->delete($memberPath, $controller . '@destroy'),
        ];
    }

    /**
     * @param list<string> $methods
     * @param Closure|array|string $handler
     */
    public function add(array $methods, string $path, Closure|array|string $handler): Route
    {
        $prefix = $this->prefixes === [] ? '' : end($this->prefixes);
        $routePath = $this->joinPaths($prefix, $path);
        $groupMiddleware = $this->groupMiddleware === [] ? [] : end($this->groupMiddleware);
        $route = new Route($methods, $routePath, $handler, $groupMiddleware);
        $signature = $route->signature();
        foreach ($this->routesBySignature[$signature] ?? [] as $registeredRoute) {
            $overlappingMethods = array_intersect($registeredRoute->methods(), $route->methods());
            if ($overlappingMethods !== []) {
                throw new InvalidArgumentException(sprintf(
                    'A route for [%s] %s is already registered.',
                    implode(', ', $overlappingMethods),
                    $route->path()
                ));
            }
        }

        $this->routesBySignature[$signature][] = $route;
        $this->routeOrder[spl_object_id($route)] = $this->nextRouteOrder++;
        $this->routes[] = $route;
        if (str_contains($route->path(), '{')) {
            $this->dynamicRoutes[] = $route;
        } else {
            $this->staticRoutes[$route->path()][] = $route;
        }

        return $route;
    }

    /** @param MiddlewareInterface|string ...$middleware */
    public function middleware(MiddlewareInterface|string ...$middleware): self
    {
        foreach ($middleware as $item) {
            if (is_string($item) && $item === '') {
                throw new InvalidArgumentException('Middleware class names must not be empty.');
            }
            $this->middleware[] = $item;
        }

        return $this;
    }

    /**
     * @param callable(self): void $callback
     * @param MiddlewareInterface|string ...$middleware
     */
    public function group(string $prefix, callable $callback, MiddlewareInterface|string ...$middleware): void
    {
        $normalizedPrefix = Route::normalizePath($prefix, true);
        $parentPrefix = $this->prefixes === [] ? '' : end($this->prefixes);
        $parentMiddleware = $this->groupMiddleware === [] ? [] : end($this->groupMiddleware);

        $this->prefixes[] = $this->joinPaths($parentPrefix, $normalizedPrefix, true);
        $this->groupMiddleware[] = [...$parentMiddleware, ...$middleware];

        try {
            $callback($this);
        } finally {
            array_pop($this->prefixes);
            array_pop($this->groupMiddleware);
        }
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }

    public function dispatch(Request $request): Response
    {
        $matchedRoute = null;
        $matchedParameters = [];
        $matchedSpecificity = -1;
        $pathMatched = false;
        $matchedPaths = [];

        foreach ($this->staticRoutes[$request->path()] ?? [] as $route) {
            $pathMatched = true;
            $matchedPaths[] = $route;
            if (in_array($request->method(), $route->methods(), true)
                && $route->specificity() > $matchedSpecificity) {
                $matchedRoute = $route;
                $matchedSpecificity = $route->specificity();
            }
        }
        if ($matchedRoute === null) {
            foreach ($this->dynamicRoutes as $route) {
                $parameters = [];
                if (!$route->matchesPath($request->path(), $parameters)) {
                    continue;
                }

                $pathMatched = true;
                $matchedPaths[] = $route;
                if (in_array($request->method(), $route->methods(), true)
                    && $route->specificity() > $matchedSpecificity) {
                    $matchedRoute = $route;
                    $matchedParameters = $parameters;
                    $matchedSpecificity = $route->specificity();
                }
            }
        }

        if ($matchedRoute !== null) {
            $request = $request->withRouteParameters($matchedParameters);
            $routeMiddleware = $matchedRoute->middlewareStack();
            $terminal = function (Request $activeRequest) use ($matchedRoute, $matchedParameters): Response {
                $response = $this->actions->dispatch(
                    $matchedRoute->handler(),
                    $activeRequest,
                    $matchedParameters
                );
                $contentType = strtolower($response->header('content-type') ?? '');
                if (str_starts_with($contentType, 'text/html')) {
                    $response = $response->withHeader('x-earjon-render-mode', $matchedRoute->renderingMode()->value);
                }

                return $response;
            };
        } else {
            $routeMiddleware = [];
            if ($pathMatched) {
                usort(
                    $matchedPaths,
                    fn (Route $left, Route $right): int =>
                        $this->routeOrder[spl_object_id($left)] <=> $this->routeOrder[spl_object_id($right)]
                );
                $allowedMethods = [];
                foreach ($matchedPaths as $route) {
                    $allowedMethods = [...$allowedMethods, ...$route->methods()];
                }
                $allowedMethods = array_values(array_unique($allowedMethods));
                $terminal = static fn (Request $activeRequest): Response => Response::text('Method Not Allowed', 405)
                    ->withHeader('allow', implode(', ', $allowedMethods));
            } else {
                $terminal = static fn (Request $activeRequest): Response => Response::text('Not Found', 404);
            }
        }

        $middleware = [];
        foreach ([...$this->middleware, ...$routeMiddleware] as $item) {
            $resolved = is_string($item) ? $this->container->get($item) : $item;
            if (!$resolved instanceof MiddlewareInterface) {
                throw new InvalidArgumentException(sprintf(
                    'Middleware "%s" must implement %s.',
                    is_string($item) ? $item : $item::class,
                    MiddlewareInterface::class
                ));
            }
            $middleware[] = $resolved;
        }

        return (new MiddlewarePipeline($middleware, $terminal))->handle($request);
    }

    private function joinPaths(string $prefix, string $path, bool $allowEmptyPath = false): string
    {
        if ($allowEmptyPath && $path === '') {
            return $prefix;
        }

        if ($prefix === '') {
            return Route::normalizePath($path);
        }

        return Route::normalizePath(rtrim($prefix, '/') . '/' . ltrim($path, '/'));
    }
}
