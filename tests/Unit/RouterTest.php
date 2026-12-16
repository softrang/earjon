<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Application\Application;
use Earjon\Container\Container;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;
use Earjon\Routing\Router;
use Earjon\Routing\RoutingServiceProvider;
use Earjon\Rendering\RenderingMode;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testItDispatchesGroupedRoutesThroughMiddlewareInOrder(): void
    {
        $recorder = new RouterTestRecorder();
        $router = new Router(new Container());
        $router->middleware(new RouterTestMiddleware('global', $recorder));
        $router->group('/api', function (Router $router) use ($recorder): void {
            $router->get('/users/{id}', static function (Request $request, string $id): Response {
                self::assertSame(['id' => $id], $request->routeParameters());

                return Response::json(['id' => $id, 'active' => $request->query('active')]);
            })->middleware(new RouterTestMiddleware('route', $recorder));
        }, new RouterTestMiddleware('group', $recorder));

        $response = $router->dispatch(Request::create('get', '/api/users/42/?active=1'));

        self::assertSame(200, $response->statusCode());
        self::assertSame('{"id":"42","active":"1"}', $response->body());
        self::assertSame([
            'before:global',
            'before:group',
            'before:route',
            'after:route',
            'after:group',
            'after:global',
        ], $recorder->events);
    }

    public function testItResolvesControllerDependenciesAndRouteParameters(): void
    {
        $router = new Router(new Container());
        $router->get('/users/{id}', [RouterTestController::class, 'show']);

        $response = $router->dispatch(Request::create('GET', '/users/7'));

        self::assertSame('user:7', $response->body());
    }

    public function testItReturnsNotFoundAndMethodNotAllowedResponses(): void
    {
        $router = new Router(new Container());
        $router->get('/users', static fn (): Response => Response::text('users'));

        $notFound = $router->dispatch(Request::create('GET', '/missing'));
        $methodNotAllowed = $router->dispatch(Request::create('POST', '/users'));

        self::assertSame(404, $notFound->statusCode());
        self::assertSame(405, $methodNotAllowed->statusCode());
        self::assertSame('GET', $methodNotAllowed->header('allow'));
    }

    public function testItAddsTheConfiguredRenderingModeToHtmlResponses(): void
    {
        $router = new Router(new Container());
        $router->get('/rendered', static fn (): Response => Response::html('<main>page</main>'))
            ->setRenderingMode(RenderingMode::HYBRID);

        $response = $router->dispatch(Request::create('GET', '/rendered'));

        self::assertSame('hybrid', $response->header('x-earjon-render-mode'));
    }

    public function testItRegistersStandardApiResourceActions(): void
    {
        $router = new Router(new Container());
        $routes = $router->apiResource('/api/users', RouterApiResourceController::class, 'user');

        self::assertCount(6, $routes);
        self::assertSame(
            ['GET', 'POST', 'GET', 'PUT', 'PATCH', 'DELETE'],
            array_map(static fn ($route): string => $route->methods()[0], $routes)
        );
        self::assertSame('user:42', $router->dispatch(Request::create('GET', '/api/users/42'))->body());
        self::assertSame('created', $router->dispatch(Request::create('POST', '/api/users'))->body());
        self::assertSame(204, $router->dispatch(Request::create('DELETE', '/api/users/42'))->statusCode());
    }

    public function testStaticRoutesTakePriorityOverEarlierParameterRoutes(): void
    {
        $router = new Router(new Container());
        $router->get('/users/{id}', static fn (Request $request, string $id): Response => Response::text('user:' . $id));
        $router->get('/users/settings', static fn (): Response => Response::text('settings'));

        self::assertSame(
            'settings',
            $router->dispatch(Request::create('GET', '/users/settings'))->body()
        );
    }

    public function testStaticIndexRetainsDynamicFallbackAndAllowedMethodRegistrationOrder(): void
    {
        $router = new Router(new Container());
        $router->get('/records/{id}', static fn (Request $request, string $id): Response =>
            Response::text('record:' . $id)
        );
        $router->post('/records/settings', static fn (): Response => Response::text('settings'));

        self::assertSame(
            'record:settings',
            $router->dispatch(Request::create('GET', '/records/settings'))->body()
        );
        self::assertSame(
            'settings',
            $router->dispatch(Request::create('POST', '/records/settings'))->body()
        );
        self::assertSame(
            'GET, POST',
            $router->dispatch(Request::create('DELETE', '/records/settings'))->header('allow')
        );
    }

    public function testItRejectsDuplicateRoutesWithTheSameMethodAndShape(): void
    {
        $router = new Router(new Container());
        $router->get('/users/{id}', static fn (): Response => Response::text('first'));

        $this->expectException(InvalidArgumentException::class);
        $router->get('/users/{name}', static fn (): Response => Response::text('second'));
    }

    public function testItRequiresActionsToReturnResponses(): void
    {
        $router = new Router(new Container());
        $router->get('/invalid', static fn (): string => 'not a response');

        $this->expectException(LogicException::class);
        $router->dispatch(Request::create('GET', '/invalid'));
    }

    public function testRoutingProviderRegistersRouterInTheApplicationContainer(): void
    {
        $application = new Application();
        $application->register(RoutingServiceProvider::class);
        $application->boot();

        self::assertInstanceOf(Router::class, $application->container()->get(Router::class));
    }
}

final class RouterTestRecorder
{
    /** @var list<string> */
    public array $events = [];
}

final class RouterTestMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $name,
        private readonly RouterTestRecorder $recorder
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $this->recorder->events[] = 'before:' . $this->name;
        $response = $handler->handle($request);
        $this->recorder->events[] = 'after:' . $this->name;

        return $response;
    }
}

final class RouterTestController
{
    public function __construct(private readonly RouterTestService $service)
    {
    }

    public function show(Request $request, string $id): Response
    {
        return Response::text($this->service->format($id));
    }
}

final class RouterTestService
{
    public function format(string $id): string
    {
        return 'user:' . $id;
    }
}

final class RouterApiResourceController
{
    public function index(): Response
    {
        return Response::json(['items' => []]);
    }

    public function store(): Response
    {
        return Response::text('created', 201);
    }

    public function show(Request $request, string $user): Response
    {
        return Response::text('user:' . $user);
    }

    public function update(Request $request, string $user): Response
    {
        return Response::text('updated:' . $user);
    }

    public function destroy(Request $request, string $user): Response
    {
        return new Response('', 204);
    }
}
