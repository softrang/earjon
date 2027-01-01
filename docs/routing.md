# Routing

Routes can use static paths or named parameters.

```php
$router->get('/users', [UserController::class, 'index']);
$router->post('/users', [UserController::class, 'store']);
$router->get('/users/{id}', [UserController::class, 'show']);
```

Supported methods include `get`, `head`, `post`, `put`, `patch`, `delete`, and `options`, plus `any()` and `add()`.

## Groups

```php
$router->group('/api/v1', static function (Router $router): void {
    $router->get('/users', [UserController::class, 'index']);
}, $apiMiddleware);
```

The router supports global middleware, group middleware, route middleware, API resources, 404 responses, and 405 responses with `Allow`.

## Parameter constraints

The current route API accepts `{name}` placeholders and does not yet provide custom regex constraints or named-route URL generation. Route signatures use placeholder matching and route specificity to select dynamic routes.
