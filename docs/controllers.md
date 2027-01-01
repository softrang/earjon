# Controllers

Controllers are ordinary PHP classes resolved by the container. Public route methods receive the `Request` first, followed by route parameters in declaration order.

```php
use Earjon\Http\Request;
use Earjon\Http\Response;

final class UserController
{
    public function show(Request $request, string $id): Response
    {
        return Response::json(['id' => $id]);
    }
}
```

Register the controller:

```php
$router->get('/users/{id}', [UserController::class, 'show']);
```

Constructor dependencies can be resolved by the container.

```php
final class UserController
{
    public function __construct(private readonly UserService $users)
    {
    }
}
```

Generate a controller:

```bash
php bin/earjon make:controller Admin/UserController
```
