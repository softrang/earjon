<?php

declare(strict_types=1);

namespace Earjon\Http;

use InvalidArgumentException;
use JsonException;

final class Request
{
    private readonly string $method;
    private readonly string $path;

    /** @var array<string, string> */
    private array $headers = [];

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        string $method,
        string $path,
        array $headers = [],
        private readonly string $body = '',
        private readonly array $queryParams = [],
        private array $attributes = []
    ) {
        $normalizedMethod = strtoupper($method);
        if (!preg_match('/^[A-Z]+$/D', $normalizedMethod)) {
            throw new InvalidArgumentException('The HTTP method is invalid.');
        }
        $this->method = $normalizedMethod;
        $this->path = self::normalizePath($path);

        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new InvalidArgumentException('Request header names and values must be strings.');
            }

            $normalizedName = strtolower($name);
            if (!self::isValidHeaderName($normalizedName)
                || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value)) {
                throw new InvalidArgumentException('A request header name or value is invalid.');
            }
            $this->headers[$normalizedName] = $value;
        }
    }

    /**
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $uri,
        array $headers = [],
        string $body = ''
    ): self {
        $parts = parse_url($uri);
        if ($parts === false) {
            throw new InvalidArgumentException('The request URI is invalid.');
        }

        $queryParams = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $queryParams);
        }

        return new self($method, $parts['path'] ?? '/', $headers, $body, $queryParams);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * Decode a JSON request body into associative PHP arrays.
     *
     * @throws HttpException
     */
    public function json(): mixed
    {
        $contentType = strtolower(trim(explode(';', $this->header('content-type') ?? '', 2)[0]));
        if (preg_match('~^application/(?:json|[a-z0-9!#$&^_.+-]+\+json)$~D', $contentType) !== 1) {
            throw new HttpException(
                'This endpoint requires a JSON request body.',
                415,
                'unsupported_media_type'
            );
        }
        if (trim($this->body) === '') {
            throw new HttpException('The JSON request body must not be empty.', 400, 'invalid_json');
        }

        try {
            return json_decode($this->body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException $exception) {
            throw new HttpException(
                'The request body contains invalid JSON.',
                400,
                'invalid_json',
                [],
                $exception
            );
        }
    }

    public function query(?string $name = null, mixed $default = null): mixed
    {
        if ($name === null) {
            return $this->queryParams;
        }

        return $this->queryParams[$name] ?? $default;
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function withAttribute(string $name, mixed $value): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Request attribute names must not be empty.');
        }

        $request = clone $this;
        $request->attributes[$name] = $value;

        return $request;
    }

    /** @param array<string, string> $parameters */
    public function withRouteParameters(array $parameters): self
    {
        return $this->withAttribute('_route_parameters', $parameters);
    }

    /** @return array<string, string> */
    public function routeParameters(): array
    {
        $parameters = $this->attribute('_route_parameters', []);

        return is_array($parameters) ? $parameters : [];
    }

    private static function normalizePath(string $path): string
    {
        if ($path === '' || $path[0] !== '/' || preg_match('/[\x00-\x1F\x7F]/', $path)
            || str_contains($path, '\\') || str_contains($path, '?') || str_contains($path, '#')) {
            throw new InvalidArgumentException('Request paths must be absolute paths without query or fragment data.');
        }

        $path = preg_replace('~/+~', '/', $path);
        if ($path === null) {
            throw new InvalidArgumentException('The request path is invalid.');
        }

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    private static function isValidHeaderName(string $name): bool
    {
        return preg_match("/^[!#$%&'*+.^_`|~0-9a-z-]+$/D", $name) === 1;
    }
}
