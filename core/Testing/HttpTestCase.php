<?php

declare(strict_types=1);

namespace Earjon\Testing;

use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\Router;

abstract class HttpTestCase
{
    public function __construct(protected readonly Router $router)
    {
    }

    public function get(string $uri, array $headers = []): Response
    {
        return $this->request('GET', $uri, $headers);
    }

    public function post(string $uri, mixed $body = null, array $headers = []): Response
    {
        $bodyString = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR);
        $headers['Content-Type'] ??= 'application/json';

        return $this->request('POST', $uri, $headers, $bodyString);
    }

    public function put(string $uri, mixed $body = null, array $headers = []): Response
    {
        $bodyString = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR);
        $headers['Content-Type'] ??= 'application/json';

        return $this->request('PUT', $uri, $headers, $bodyString);
    }

    public function patch(string $uri, mixed $body = null, array $headers = []): Response
    {
        $bodyString = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR);
        $headers['Content-Type'] ??= 'application/json';

        return $this->request('PATCH', $uri, $headers, $bodyString);
    }

    public function delete(string $uri, array $headers = []): Response
    {
        return $this->request('DELETE', $uri, $headers);
    }

    protected function request(
        string $method,
        string $uri,
        array $headers = [],
        string $body = ''
    ): Response {
        return $this->router->dispatch(Request::create($method, $uri, $headers, $body));
    }
}
