<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Api\ApiMiddleware;
use Earjon\Api\ApiResponder;
use Earjon\Container\Container;
use Earjon\Database\Query\Paginator;
use Earjon\Http\HttpException;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\Router;
use Earjon\Debug\ApiDocumentation;
use Earjon\Debug\ApplicationDebugger;
use Earjon\Debug\RequestProfiler;
use Earjon\Debug\ProfilerMiddleware;
use Earjon\Testing\HttpTestCase;
use Earjon\Testing\ResponseAssertions;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    public function testItBuildsSuccessCreatedPaginatedAndErrorEnvelopes(): void
    {
        $responder = new ApiResponder();
        $success = $responder->success(['id' => 7], 200, ['request_id' => 'req-1']);
        $created = $responder->created(['id' => 8], '/api/users/8');
        $page = $responder->paginated(new Paginator([['id' => 1]], 5, 2, 2));
        $error = $responder->error(422, 'validation_failed', 'The request is invalid.', [
            'fields' => ['email' => ['Enter a valid email address.']],
        ]);
        $noContent = $responder->noContent();

        self::assertSame('{"data":{"id":7},"meta":{"request_id":"req-1"}}', $success->body());
        self::assertSame('application/json; charset=UTF-8', $success->header('content-type'));
        self::assertSame(201, $created->statusCode());
        self::assertSame('/api/users/8', $created->header('location'));
        self::assertSame(204, $noContent->statusCode());
        self::assertSame('', $noContent->body());

        $pageData = json_decode($page->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([['id' => 1]], $pageData['data']);
        self::assertSame([
            'current_page' => 2,
            'per_page' => 2,
            'total' => 5,
            'total_pages' => 3,
            'has_more_pages' => true,
        ], $pageData['meta']['pagination']);

        self::assertSame(422, $error->statusCode());
        self::assertSame('validation_failed', json_decode($error->body(), true, 512, JSON_THROW_ON_ERROR)['error']['code']);
    }

    public function testApiMiddlewareNegotiatesJsonAndSerializesHttpExceptions(): void
    {
        $responder = new ApiResponder();
        $router = new Router(new Container());
        $router->group('/api/v1', static function (Router $router) use ($responder): void {
            $router->post('/echo', static function (Request $request) use ($responder): Response {
                return $responder->success($request->json());
            });
            $router->get('/failure', static function (): Response {
                throw new HttpException('The resource is unavailable.', 404, 'not_found');
            });
        }, new ApiMiddleware($responder));

        $success = $router->dispatch(Request::create(
            'POST',
            '/api/v1/echo',
            ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            '{"value":"ok"}'
        ));
        self::assertSame(200, $success->statusCode());
        self::assertSame('{"data":{"value":"ok"},"meta":{}}', $success->body());

        $invalidJson = $router->dispatch(Request::create(
            'POST',
            '/api/v1/echo',
            ['Content-Type' => 'application/json'],
            '{'
        ));
        self::assertSame(400, $invalidJson->statusCode());
        self::assertSame('invalid_json', json_decode($invalidJson->body(), true, 512, JSON_THROW_ON_ERROR)['error']['code']);

        $notAcceptable = $router->dispatch(Request::create(
            'GET',
            '/api/v1/failure',
            ['Accept' => 'text/html, application/json;q=0']
        ));
        self::assertSame(406, $notAcceptable->statusCode());

        $notFound = $router->dispatch(Request::create(
            'GET',
            '/api/v1/failure',
            ['Accept' => 'application/json']
        ));
        self::assertSame(404, $notFound->statusCode());
        self::assertSame('not_found', json_decode($notFound->body(), true, 512, JSON_THROW_ON_ERROR)['error']['code']);
    }

    public function testDeveloperToolsProfileRequestsGenerateOpenApiAndAssertResponses(): void
    {
        $container = new Container();
        $router = new Router($container);
        $router->middleware(new ProfilerMiddleware($profiler = new RequestProfiler()));
        $router->get('/api/users/{id}', static fn (): Response => Response::json(['id' => 1]))
            ->metadata([
                'summary' => 'Get a user',
                'description' => 'Returns a user record.',
                'deprecated' => false,
                'responses' => [
                    '200' => ['description' => 'User found'],
                ],
            ]);

        $response = $router->dispatch(Request::create('GET', '/api/users/1'));
        ResponseAssertions::assertStatus($response, 200);
        ResponseAssertions::assertHeader($response, 'content-type', 'application/json; charset=UTF-8');
        ResponseAssertions::assertJson($response, ['id' => 1]);

        self::assertCount(1, $profiler->all());
        self::assertSame('GET', $profiler->all()[0]->method);
        self::assertSame('/api/users/1', $profiler->all()[0]->path);

        $document = (new ApiDocumentation($router, 'EARJON Test API', '2.0.0'))->openApi();
        self::assertSame('EARJON Test API', $document['info']['title']);
        self::assertArrayHasKey('/api/users/{id}', $document['paths']);
        self::assertSame('Get a user', $document['paths']['/api/users/{id}']['get']['summary']);
    }

    public function testDebuggerRecordsExceptionsWithoutExecutingApplicationCode(): void
    {
        $debugger = new ApplicationDebugger();
        $record = $debugger->record(
            new \RuntimeException('debug detail'),
            ['controller' => 'UsersController']
        );

        self::assertSame(\RuntimeException::class, $record['class']);
        self::assertSame('debug detail', $record['message']);
        self::assertSame(['controller' => 'UsersController'], $record['context']);
        self::assertCount(1, $debugger->exceptions());
        $debugger->clear();
        self::assertSame([], $debugger->exceptions());
    }
}
