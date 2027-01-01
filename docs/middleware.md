# Middleware

Middleware implements `Earjon\Routing\MiddlewareInterface` and calls the next handler.

```php
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;

final class TimingMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        return $handler->handle($request);
    }
}
```

Attach middleware globally, by route group, or to a route:

```php
$router->middleware(new TimingMiddleware());

$router->group('/api', static function (Router $router): void {
    $router->get('/users', [UserController::class, 'index']);
}, new TimingMiddleware());

$router->get('/private', [PrivateController::class, 'show'])
    ->middleware(new TimingMiddleware());
```

The router resolves middleware strings through the container. Middleware must return an EARJON `Response`.
