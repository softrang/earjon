# API responses

EARJON API responses use `ApiResponder` for consistent JSON envelopes.

```php
$responder = new ApiResponder();

return $responder->success(['id' => 7], 200, ['request_id' => 'req-1']);
return $responder->created(['id' => 8], '/api/users/8');
return $responder->noContent();
```

API middleware negotiates JSON `Accept` headers and serializes `HttpException` values.

```php
$router->group('/api/v1', function (Router $router): void {
    // Register API routes.
}, new ApiMiddleware($responder));
```

Route metadata can generate OpenAPI 3.0.3 data:

```php
$router->get('/users/{id}', $handler)->metadata([
    'summary' => 'Get a user',
    'responses' => [
        '200' => ['description' => 'User found'],
    ],
]);

$json = (new ApiDocumentation($router))->openApiJson();
```

The documentation generator does not infer request bodies, schemas, or authentication from arbitrary controller reflection.
