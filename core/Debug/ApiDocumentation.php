<?php

declare(strict_types=1);

namespace Earjon\Debug;

use Earjon\Routing\Route;
use Earjon\Routing\Router;
use InvalidArgumentException;
use JsonException;

final class ApiDocumentation
{
    public function __construct(
        private readonly Router $router,
        private readonly string $title = 'EARJON API',
        private readonly string $version = '1.0.0'
    ) {
        if ($title === '' || $version === '') {
            throw new InvalidArgumentException('API documentation title and version must not be empty.');
        }
    }

    /** @throws JsonException */
    public function openApi(): array
    {
        $paths = [];
        foreach ($this->router->routes() as $route) {
            $path = $this->openApiPath($route);
            foreach ($route->methods() as $method) {
                $method = strtolower($method);
                if ($method === 'head') {
                    continue;
                }
                $operation = [
                    'summary' => (string) $route->meta('summary', ''),
                    'description' => (string) $route->meta('description', ''),
                    'responses' => (object) $this->responses($route),
                ];
                if ($route->meta('deprecated', false) === true) {
                    $operation['deprecated'] = true;
                }
                $paths[$path][$method] = $operation;
            }
        }

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => $this->title,
                'version' => $this->version,
            ],
            'paths' => $paths,
        ];
    }

    /** @throws JsonException */
    public function openApiJson(int $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES): string
    {
        return json_encode($this->openApi(), $flags | JSON_THROW_ON_ERROR);
    }

    private function openApiPath(Route $route): string
    {
        return preg_replace('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', '{$1}', $route->path()) ?? $route->path();
    }

    /** @return array<string, mixed> */
    private function responses(Route $route): array
    {
        $responses = $route->meta('responses');
        if (is_array($responses) && $responses !== []) {
            return $responses;
        }

        return [
            '200' => [
                'description' => 'Successful response',
            ],
        ];
    }
}
