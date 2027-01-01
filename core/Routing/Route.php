<?php

declare(strict_types=1);

namespace Earjon\Routing;

use Closure;
use Earjon\Http\Request;
use Earjon\Rendering\RenderingMode;
use InvalidArgumentException;

final class Route
{
    /** @var list<string> */
    private array $methods;

    /** @var list<MiddlewareInterface|string> */
    private array $middleware = [];

    /** @var list<string> */
    private array $parameterNames = [];

    private string $pattern;
    private string $signature;
    private RenderingMode $renderingMode = RenderingMode::SSR;
    private array $metadata = [];

    /**
     * @param list<string> $methods
     * @param Closure|array|string $handler
     * @param list<MiddlewareInterface|string> $middleware
     */
    public function __construct(
        array $methods,
        private readonly string $path,
        private readonly Closure|array|string $handler,
        array $middleware = []
    ) {
        if ($methods === []) {
            throw new InvalidArgumentException('A route must support at least one HTTP method.');
        }

        foreach ($methods as $method) {
            if (!is_string($method) || preg_match('/^[A-Za-z]+$/D', $method) !== 1) {
                throw new InvalidArgumentException('Route methods must be valid HTTP method names.');
            }
        }
        $this->methods = array_values(array_unique(array_map('strtoupper', $methods)));
        $this->compilePattern();
        $this->middleware(...$middleware);
    }

    /** @return list<string> */
    public function methods(): array
    {
        return $this->methods;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function setRenderingMode(RenderingMode $mode): self
    {
        $this->renderingMode = $mode;

        return $this;
    }

    public function renderingMode(): RenderingMode
    {
        return $this->renderingMode;
    }

    /** @param array<string, mixed> $metadata */
    public function metadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function meta(string $name, mixed $default = null): mixed
    {
        return $this->metadata[$name] ?? $default;
    }

    /** @return array<string, mixed> */
    public function metadataAll(): array
    {
        return $this->metadata;
    }

    /** @return Closure|array|string */
    public function handler(): Closure|array|string
    {
        return $this->handler;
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

    /** @return list<MiddlewareInterface|string> */
    public function middlewareStack(): array
    {
        return $this->middleware;
    }

    public function signature(): string
    {
        return $this->signature;
    }

    public function specificity(): int
    {
        return strlen(preg_replace('/\{[A-Za-z_][A-Za-z0-9_]*\}/', '', $this->path) ?? $this->path);
    }

    public function matchesPath(string $path, ?array &$parameters = null): bool
    {
        if (preg_match($this->pattern, $path, $matches) !== 1) {
            $parameters = null;

            return false;
        }

        $parameters = [];
        foreach ($this->parameterNames as $name) {
            $parameters[$name] = rawurldecode($matches[$name]);
        }

        return true;
    }

    public static function normalizePath(string $path, bool $allowEmpty = false): string
    {
        if ($allowEmpty && $path === '') {
            return '';
        }
        if ($path === '' || $path[0] !== '/' || preg_match('/[\x00-\x1F\x7F]/', $path)
            || str_contains($path, '\\') || str_contains($path, '?') || str_contains($path, '#')) {
            throw new InvalidArgumentException('Route paths must be absolute paths without query or fragment data.');
        }

        $path = preg_replace('~/+~', '/', $path);
        if ($path === null) {
            throw new InvalidArgumentException('The route path is invalid.');
        }
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    private function compilePattern(): void
    {
        $normalizedPath = self::normalizePath($this->path);
        if ($normalizedPath !== $this->path) {
            throw new InvalidArgumentException('Route paths must be normalized before they are registered.');
        }

        $pattern = '';
        $offset = 0;
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $this->path, $matches, PREG_OFFSET_CAPTURE);
        $literalPath = preg_replace('/\{[A-Za-z_][A-Za-z0-9_]*\}/', '', $this->path);
        if ($literalPath === null || str_contains($literalPath, '{') || str_contains($literalPath, '}')) {
            throw new InvalidArgumentException('Route parameters must use the "{name}" syntax.');
        }

        foreach ($matches[0] as $index => [$placeholder, $position]) {
            $pattern .= preg_quote(substr($this->path, $offset, $position - $offset), '~');
            $name = $matches[1][$index][0];
            if (in_array($name, $this->parameterNames, true)) {
                throw new InvalidArgumentException(sprintf('Route parameter "%s" is declared more than once.', $name));
            }
            $this->parameterNames[] = $name;
            $pattern .= '(?P<' . $name . '>[^/]+)';
            $offset = $position + strlen($placeholder);
        }

        $remaining = substr($this->path, $offset);
        $pattern .= preg_quote($remaining, '~');
        $this->pattern = '~^' . $pattern . '$~D';
        $this->signature = preg_replace('/\{[A-Za-z_][A-Za-z0-9_]*\}/', '{}', $this->path) ?? $this->path;
    }
}
