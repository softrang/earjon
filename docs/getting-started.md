# Getting started

## Create an application

```bash
php bin/earjon new my-app
cd my-app
composer install --no-interaction
```

Copy the environment example only if it has application-specific values:

```bash
copy .env.example .env
```

On Unix-like systems:

```bash
cp .env.example .env
```

## Application bootstrap

The generated `bootstrap/app.php` creates an application, registers providers, boots them, and requires the route file.

```php
$application = new Earjon\Application\Application();
$application->register(Earjon\Routing\RoutingServiceProvider::class);
$application->boot();

$router = $application->container()->get(Earjon\Routing\Router::class);
```

## Register a route

```php
use Earjon\Http\Request;
use Earjon\Http\Response;

$router->get('/hello/{name}', static fn (Request $request): Response =>
    Response::text('Hello ' . $request->routeParameters()['name'])
);
```

## Run locally

```bash
php bin/earjon serve --host=127.0.0.1 --port=8000
```

The built-in server is for development only.
