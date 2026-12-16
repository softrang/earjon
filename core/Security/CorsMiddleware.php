<?php

declare(strict_types=1);

namespace Earjon\Security;

use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;
use InvalidArgumentException;

final class CorsMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private array $origins;

    /** @var list<string> */
    private array $methods;

    /** @var list<string> */
    private array $headers;

    /**
     * @param list<string> $origins
     * @param list<string> $methods
     * @param list<string> $headers
     */
    public function __construct(
        array $origins,
        array $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        array $headers = ['Content-Type', 'Authorization', 'X-CSRF-Token'],
        private readonly bool $allowCredentials = false,
        private readonly int $maxAge = 600
    ) {
        if ($origins === [] || $maxAge < 0) {
            throw new InvalidArgumentException('CORS requires at least one origin and a non-negative max age.');
        }
        $normalizedOrigins = [];
        foreach ($origins as $origin) {
            if (!is_string($origin)) {
                throw new InvalidArgumentException('CORS origins must be strings.');
            }
            $normalizedOrigins[] = self::normalizeOrigin($origin);
        }
        $this->origins = array_values(array_unique($normalizedOrigins));
        if (in_array('*', $this->origins, true) && $allowCredentials) {
            throw new InvalidArgumentException('CORS wildcard origins cannot be combined with credentials.');
        }

        $normalizedMethods = [];
        foreach ($methods as $method) {
            if (!is_string($method) || preg_match('/^[A-Za-z]+$/D', $method) !== 1) {
                throw new InvalidArgumentException('CORS methods must be valid HTTP methods.');
            }
            $normalizedMethods[] = strtoupper($method);
        }
        $this->methods = array_values(array_unique($normalizedMethods));
        $normalizedHeaders = [];
        foreach ($headers as $header) {
            if (!is_string($header) || preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $header) !== 1) {
                throw new InvalidArgumentException('CORS request header names are invalid.');
            }
            $normalizedHeaders[] = strtolower($header);
        }
        $this->headers = array_values(array_unique($normalizedHeaders));
        if ($this->methods === []) {
            throw new InvalidArgumentException('At least one CORS method must be allowed.');
        }
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $origin = $request->header('origin');
        if ($origin === null) {
            return $handler->handle($request);
        }
        $normalizedOrigin = self::tryNormalizeOrigin($origin);
        if ($normalizedOrigin === null || !$this->originAllowed($normalizedOrigin)) {
            if ($request->method() === 'OPTIONS' && $request->header('access-control-request-method') !== null) {
                return Response::text('CORS request denied.', 403);
            }

            return $handler->handle($request);
        }

        $requestedMethod = $request->header('access-control-request-method');
        if ($request->method() === 'OPTIONS' && $requestedMethod !== null) {
            return $this->preflight($request, $normalizedOrigin, strtoupper($requestedMethod));
        }

        return $this->addHeaders($handler->handle($request), $normalizedOrigin);
    }

    private function preflight(Request $request, string $origin, string $method): Response
    {
        if (!in_array($method, $this->methods, true)
            || !$this->requestedHeadersAllowed($request->header('access-control-request-headers'))) {
            return Response::text('CORS request denied.', 403);
        }

        $response = $this->addHeaders(new Response('', 204), $origin)
            ->withHeader('access-control-allow-methods', implode(', ', $this->methods));
        if ($this->headers !== []) {
            $response = $response->withHeader('access-control-allow-headers', implode(', ', $this->headers));
        }
        if ($this->maxAge > 0) {
            $response = $response->withHeader('access-control-max-age', (string) $this->maxAge);
        }

        return $response;
    }

    private function addHeaders(Response $response, string $origin): Response
    {
        $allowOrigin = in_array('*', $this->origins, true) && !$this->allowCredentials
            ? '*'
            : $origin;
        $response = $response
            ->withHeader('access-control-allow-origin', $allowOrigin)
            ->withHeader('vary', $this->appendVary($response->header('vary'), 'Origin'));

        if ($this->allowCredentials) {
            $response = $response->withHeader('access-control-allow-credentials', 'true');
        }

        return $response;
    }

    private function requestedHeadersAllowed(?string $requestHeaders): bool
    {
        if ($requestHeaders === null || trim($requestHeaders) === '') {
            return true;
        }
        foreach (explode(',', $requestHeaders) as $header) {
            if (!in_array(strtolower(trim($header)), $this->headers, true)) {
                return false;
            }
        }

        return true;
    }

    private function originAllowed(string $origin): bool
    {
        return in_array('*', $this->origins, true) || in_array($origin, $this->origins, true);
    }

    private function appendVary(?string $existing, string $value): string
    {
        if ($existing === null || trim($existing) === '') {
            return $value;
        }
        if (in_array('*', array_map('trim', explode(',', $existing)), true)) {
            return $existing;
        }
        foreach (explode(',', $existing) as $entry) {
            if (strcasecmp(trim($entry), $value) === 0) {
                return $existing;
            }
        }

        return $existing . ', ' . $value;
    }

    private static function normalizeOrigin(string $origin): string
    {
        $normalized = self::tryNormalizeOrigin($origin);
        if ($normalized === null) {
            throw new InvalidArgumentException(sprintf('The CORS origin "%s" is invalid.', $origin));
        }

        return $normalized;
    }

    private static function tryNormalizeOrigin(string $origin): ?string
    {
        if ($origin === '*') {
            return '*';
        }
        $parts = parse_url($origin);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))) {
            return null;
        }
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }
}
