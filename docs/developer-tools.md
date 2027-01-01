# Developer tools

EARJON developer tools are opt-in and can be used independently of the application runtime.

## Request profiling

```php
$profiler = new RequestProfiler();
$middleware = new ProfilerMiddleware($profiler);
$profiles = $profiler->all();
```

Register the middleware where request timing data should be collected. Profiling is not enabled by default.

## Query profiling

Existing `QueryProfiler` instances listen to connection query events:

```php
$queries = new QueryProfiler($connection);
$slow = $queries->slowQueries();
$repeated = $queries->potentialNPlusOneQueries();
```

## Debug toolbar

```php
$toolbar = new DebugToolbar($requestProfiler, $queryProfiler);
```

The toolbar appends a JSON script containing request and query metadata only to HTML responses. It must not be enabled in production.

## Application debugger

`ApplicationDebugger` records exception class, message, file, line, trace, and caller-provided context. It should be used behind a development-only policy and must redact secrets and credentials.

## API documentation

Attach metadata to routes:

```php
$router->get('/users/{id}', $handler)->metadata([
    'summary' => 'Get a user',
    'description' => 'Returns a user record.',
    'responses' => [
        '200' => ['description' => 'User found'],
    ],
]);

$documentation = new ApiDocumentation($router, 'EARJON API', '1.0.0');
$json = $documentation->openApiJson();
```

The generator emits OpenAPI 3.0.3 data. Route metadata is the source of operation summaries and response descriptions.

## HTTP testing utilities

```php
final class UsersHttpTest extends HttpTestCase
{
    public function testIndex(): void
    {
        $response = $this->get('/users');
        ResponseAssertions::assertStatus($response, 200);
    }
}
```

`HttpTestCase` provides GET, POST, PUT, PATCH, and DELETE helpers. `ResponseAssertions` provides status, header, and exact JSON assertions.
