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
     * @param array<string, string> $cookies
     * @param array<string, mixed> $uploadedFiles
     * @param array<string, mixed> $server
     */
    public function __construct(
        string $method,
        string $path,
        array $headers = [],
        private readonly string $body = '',
        private readonly array $queryParams = [],
        private array $attributes = [],
        private readonly array $cookies = [],
        private readonly array $uploadedFiles = [],
        private readonly array $server = []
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
        string $body = '',
        array $cookies = [],
        array $server = [],
        array $uploadedFiles = []
    ): self {
        $parts = parse_url($uri);
        if ($parts === false) {
            throw new InvalidArgumentException('The request URI is invalid.');
        }

        $queryParams = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $queryParams);
        }

        return new self(
            $method,
            $parts['path'] ?? '/',
            $headers,
            $body,
            $queryParams,
            [],
            $cookies,
            $uploadedFiles,
            $server
        );
    }

    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $headers = [];
        if (function_exists('getallheaders')) {
            $systemHeaders = getallheaders();
            if (is_array($systemHeaders)) {
                foreach ($systemHeaders as $name => $value) {
                    if (is_string($name) && is_string($value)) {
                        $headers[$name] = $value;
                    }
                }
            }
        }
        foreach ($server as $name => $value) {
            if (is_string($name) && is_string($value) && str_starts_with($name, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($name, 5))] = $value;
            }
        }
        foreach (['CONTENT_TYPE', 'CONTENT_LENGTH'] as $name) {
            if (isset($server[$name]) && is_string($server[$name])) {
                $headers[$name === 'CONTENT_TYPE' ? 'Content-Type' : 'Content-Length'] = $server[$name];
            }
        }

        $uri = is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '/';
        $method = is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : 'GET';
        $body = file_get_contents('php://input');
        if ($body === false) {
            $body = '';
        }
        $cookies = [];
        foreach ($_COOKIE as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $cookies[$name] = $value;
            }
        }

        return self::create(
            $method,
            $uri,
            $headers,
            $body,
            $cookies,
            $server,
            self::normalizeUploadedFiles($_FILES)
        );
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

    public function cookie(string $name, mixed $default = null): mixed
    {
        return $this->cookies[$name] ?? $default;
    }

    /** @return array<string, string> */
    public function cookies(): array
    {
        return $this->cookies;
    }

    public function uploadedFile(string $name): mixed
    {
        return $this->uploadedFiles[$name] ?? null;
    }

    /** @return array<string, mixed> */
    public function uploadedFiles(): array
    {
        return $this->uploadedFiles;
    }

    public function server(string $name, mixed $default = null): mixed
    {
        return $this->server[$name] ?? $default;
    }

    /** @return array<string, mixed> */
    public function serverParams(): array
    {
        return $this->server;
    }

    public function clientIp(?string $default = null): ?string
    {
        $ip = $this->attribute('_client_ip');
        if (is_string($ip)) {
            return $ip;
        }
        $ip = $this->server('REMOTE_ADDR');

        return is_string($ip) ? $ip : $default;
    }

    public function isSecure(): bool
    {
        $scheme = $this->attribute('_scheme');
        if (is_string($scheme)) {
            return strtolower($scheme) === 'https';
        }

        $https = $this->server('HTTPS');

        return is_string($https) && strtolower($https) !== 'off' && $https !== '';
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

    /** @param array<string, mixed> $files */
    private static function normalizeUploadedFiles(array $files): array
    {
        $normalized = [];
        foreach ($files as $name => $definition) {
            if (!is_string($name) || !is_array($definition)) {
                continue;
            }
            if (array_key_exists('name', $definition)
                && is_string($definition['name'])
                && array_key_exists('tmp_name', $definition)
                && is_string($definition['tmp_name'])) {
                $normalized[$name] = new UploadedFile(
                    $definition['name'],
                    $definition['tmp_name'],
                    is_int($definition['error'] ?? null) ? $definition['error'] : UPLOAD_ERR_NO_FILE,
                    is_string($definition['type'] ?? null) ? $definition['type'] : null,
                    is_int($definition['size'] ?? null) ? $definition['size'] : 0
                );
                continue;
            }

            $names = $definition['name'] ?? null;
            $temporaryPaths = $definition['tmp_name'] ?? null;
            $errors = $definition['error'] ?? null;
            $types = $definition['type'] ?? null;
            $sizes = $definition['size'] ?? null;
            if (is_array($names) && is_array($temporaryPaths)) {
                $entries = [];
                foreach ($names as $index => $fileName) {
                    if (!is_string($fileName) || !isset($temporaryPaths[$index]) || !is_string($temporaryPaths[$index])) {
                        continue;
                    }
                    $entries[$index] = new UploadedFile(
                        $fileName,
                        $temporaryPaths[$index],
                        is_array($errors) && is_int($errors[$index] ?? null) ? $errors[$index] : UPLOAD_ERR_NO_FILE,
                        is_array($types) && is_string($types[$index] ?? null) ? $types[$index] : null,
                        is_array($sizes) && is_int($sizes[$index] ?? null) ? $sizes[$index] : 0
                    );
                }
                $normalized[$name] = array_values($entries);
            }
        }

        return $normalized;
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
