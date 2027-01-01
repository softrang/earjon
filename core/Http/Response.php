<?php

declare(strict_types=1);

namespace Earjon\Http;

use InvalidArgumentException;
use JsonException;

final class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    /** @var array<string, Cookie> */
    private array $cookies = [];

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private string $body = '',
        private int $statusCode = 200,
        array $headers = []
    ) {
        $this->assertValidStatus($statusCode);
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new InvalidArgumentException('Response header names and values must be strings.');
            }
            $this->headers[self::normalizeHeaderName($name)] = self::validateHeaderValue($value);
        }
    }

    /** @param array<string, string> $headers */
    public static function text(string $body, int $statusCode = 200, array $headers = []): self
    {
        $response = new self($body, $statusCode, $headers);

        return $response->header('content-type') === null
            ? $response->withHeader('content-type', 'text/plain; charset=UTF-8')
            : $response;
    }

    /** @param array<string, string> $headers */
    public static function html(string $body, int $statusCode = 200, array $headers = []): self
    {
        $response = new self($body, $statusCode, $headers);

        return $response->header('content-type') === null
            ? $response->withHeader('content-type', 'text/html; charset=UTF-8')
            : $response;
    }

    /**
     * @param array<string, string> $headers
     * @throws JsonException
     */
    public static function json(mixed $data, int $statusCode = 200, array $headers = []): self
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $response = new self($body, $statusCode, $headers);

        return $response->header('content-type') === null
            ? $response->withHeader('content-type', 'application/json; charset=UTF-8')
            : $response;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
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

    public function withBody(string $body): self
    {
        $response = clone $this;
        $response->body = $body;

        return $response;
    }

    public function withStatus(int $statusCode): self
    {
        $this->assertValidStatus($statusCode);
        $response = clone $this;
        $response->statusCode = $statusCode;

        return $response;
    }

    public function withHeader(string $name, string $value): self
    {
        $response = clone $this;
        $response->headers[self::normalizeHeaderName($name)] = self::validateHeaderValue($value);

        return $response;
    }

    public function withCookie(Cookie $cookie): self
    {
        $response = clone $this;
        $response->cookies[$cookie->name()] = $cookie;

        return $response;
    }

    public function cookie(string $name): ?Cookie
    {
        return $this->cookies[$name] ?? null;
    }

    /** @return array<string, Cookie> */
    public function cookies(): array
    {
        return $this->cookies;
    }

    /** @return list<string> */
    public function cookieHeaders(): array
    {
        return array_values(array_map(
            static fn (Cookie $cookie): string => $cookie->toHeaderValue(),
            $this->cookies
        ));
    }

    private function assertValidStatus(int $statusCode): void
    {
        if ($statusCode < 100 || $statusCode > 599) {
            throw new InvalidArgumentException('HTTP status codes must be between 100 and 599.');
        }
    }

    private static function normalizeHeaderName(string $name): string
    {
        $normalized = strtolower($name);
        if (preg_match("/^[!#$%&'*+.^_`|~0-9a-z-]+$/D", $normalized) !== 1) {
            throw new InvalidArgumentException('The HTTP header name is invalid.');
        }

        return $normalized;
    }

    private static function validateHeaderValue(string $value): string
    {
        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('HTTP header values must not contain control characters.');
        }

        return $value;
    }
}
