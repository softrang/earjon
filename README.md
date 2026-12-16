# EARJON

EARJON is an independent full-stack framework built with PHP and native JavaScript ES modules.

## Requirements

- PHP 8.4 or newer
- Composer
- PDO and the PDO driver for the configured database (`pdo_sqlite`, `pdo_mysql`, or `pdo_pgsql`)
- Node.js 20 or newer to run JavaScript tests and build the frontend engine (esbuild is build-time only; there are no runtime npm dependencies)

EARJON is currently an unreleased framework project. Its APIs and package availability are not yet covered by a stable release commitment. See the [architecture overview](docs/architecture.md), [changelog](CHANGELOG.md), and [release checklist](docs/release-checklist.md).

## Installation status

The selected Composer package name is `earjon/earjon`. EARJON is not yet hosted in a Git repository or published to Packagist, so `composer require earjon/earjon` is **not currently available**. Packagist search and the exact package endpoint currently show no listing; vendor-account registration/ownership must still be confirmed by maintainers before publication.

After maintainers confirm the Packagist vendor account and publish the package, install it in an application with:

```sh
composer require earjon/earjon
```

For framework development, work from a source checkout and install its development dependencies:

```sh
composer install --no-interaction
composer test
npm ci
npm test
npm run build
```

The framework's CLI is available in this checkout as `php bin/earjon list`. Generated applications currently require `earjon/earjon:^1.0`; this constraint will only resolve after a compatible stable release or an explicitly configured development VCS repository is available. The framework source autoloads through Composer's `Earjon\\` PSR-4 mapping; no manual copying of framework files is needed after a successful Composer installation.

## Application core

The application owns a PSR-11-compatible dependency container and registers service providers before boot:

```php
use Earjon\Application\Application;
use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class AppServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(Clock::class, SystemClock::class);
    }

    public function boot(ContainerInterface $container): void
    {
        // Perform provider initialization after all providers have registered.
    }
}

$application = new Application();
$application->register(AppServiceProvider::class);
$application->boot();

$clock = $application->container()->get(Clock::class);
```

Providers register dependencies before boot hooks run. Booting is idempotent; if a provider boot hook throws, the exception is propagated and a later retry skips providers that already completed successfully.

The container supports transient bindings, shared singleton bindings, prebuilt instances, automatic constructor injection, and explicit runtime constructor parameters with `make()`. Constructor parameters without a class type or default must be supplied explicitly.

## Tests

```sh
composer test
```

## Routing and MVC

Register the routing provider to make the router available through the application container:

```php
use Earjon\Application\Application;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\Router;
use Earjon\Routing\RoutingServiceProvider;

$application = new Application();
$application->register(RoutingServiceProvider::class);
$application->boot();

$router = $application->container()->get(Router::class);
$router->get('/users/{id}', [UserController::class, 'show']);

$response = $router->dispatch(Request::create('GET', '/users/42'));
```

Route actions receive the request first, followed by path parameters in declaration order, and must return an EARJON `Response`. Controller instances are resolved from the container, including constructor dependencies. The router supports common HTTP verbs, nested prefixed groups, named path parameters, 404/405 responses, and global, group, and route middleware. Middleware implements `Earjon\Routing\MiddlewareInterface`.

PHP views can be rendered with `Earjon\View\Renderer`. Configure its constructor with the trusted views directory; use dot or slash notation for template names and `render($view, $data, $layout)` for layouts. Templates are PHP files and therefore should only contain application-controlled code. Escape dynamic text with `$this->escape($value)`.

Phase 3 introduced in-process HTTP request/response objects, routing, middleware, controller dispatch, and PHP view rendering. The CLI's `earjon serve` command was added in Phase 10 and uses PHP's built-in development server. Do not use that server for production deployments; configure a production web server with `public/` as its document root and route application requests to `public/index.php`.

## Database, query builder, and ORM

Configure named PDO connections and register the database provider:

```php
use Earjon\Application\Application;
use Earjon\Database\ConnectionManager;
use Earjon\Database\DatabaseServiceProvider;

$application = new Application();
$application->register(new DatabaseServiceProvider([
    'primary' => ['driver' => 'sqlite', 'database' => __DIR__ . '/earjon.sqlite'],
], 'primary'));
$application->boot();

$database = $application->container()->get(ConnectionManager::class)->connection();
$users = $database->table('users')
    ->where('active', true)
    ->orderBy('id')
    ->paginate(1, 25);
```

Connection settings support `sqlite`, `mysql`, and `pgsql` (also `postgres`); MySQL and PostgreSQL require their respective PDO extensions. SQL values are bound parameters. Table and column names are validated and quoted for each dialect. Unbounded `update()` and `delete()` operations are rejected unless a `where()` condition is added.

`SchemaBuilder` provides portable table creation helpers. Implement `MigrationInterface` for `up()`/`down()` migrations and pass migration instances to `MigrationRunner::migrate()` or `rollback()`. Migration methods receive a connection for additional driver-specific DDL. Implement `SeederInterface` and pass seeder instances to `SeederRunner`; each seeder runs in a transaction.

Models extend `Earjon\Database\ORM\Model`, declare `$table` and `$fillable`, and can opt into `$timestamps` and `$softDeletes`. `Model::query($connection)` provides filtering, relations (`hasMany`/`belongsTo`), and pagination. Database connections can register `QueryExecuted` listeners for SQL execution timing and row counts.

Phase 4 provides the PDO connection manager, SQLite/MySQL/PostgreSQL dialects, query builder, basic active-record ORM and relationships, pagination, soft deletes, schema helpers, migration runner, seeders, transactions, and query events. Native PostgreSQL execution was not available in the local PHP installation; only its dialect SQL and generated-ID path are covered locally.

## JavaScript engine

The dependency-free frontend engine is available from `js/core/index.js` as native ES modules. It includes reactive state and scheduling, components and lifecycle hooks, a safe DOM renderer, event delegation, a component registry, application plugins and provided services, a browser history router, an HTTP client, form serialization and validation, and configurable error handlers.

```js
import { createApp, defineComponent, h } from './js/core/index.js';

const Counter = defineComponent({
    setup() {
        return { count: 0 };
    },
    render({ state }) {
        return h('button', {
            onClick: () => state.count++,
        }, `Count ${state.count}`);
    },
});

createApp(Counter).mount('#app');
```

`h()` renders text as text nodes and does not accept inline event attributes, unsafe URL schemes, scripts, stylesheets, or raw HTML properties. The `html` tagged template supports safe dynamic text and primitive attributes; it rejects unsafe URLs and executable/embedded elements. Use vnode event props such as `onClick` for event binding. Do not treat framework rendering as a substitute for validating data on the server.

Run the JavaScript unit suite with `npm test`. A browser integration fixture is available at `tests/browser/phase5.html`; serve the project root over HTTP and open that page in a modern browser to exercise DOM rendering, components, navigation, forms, and HTTP behavior.

Build the framework's browser-targeted native ES-module distribution with `npm ci` followed by `npm run build`. The minified ESM bundle and external source map are written to `dist/earjon.js` and `dist/earjon.js.map`. This bundles the framework engine, not an application-specific entry point, and it does not auto-mount an app. Copy the bundle into the application's public asset directory and import it from the app's own startup module. No JavaScript runtime package is required.

## SSR, CSR, and hydration

`Earjon\Rendering\ServerRenderer` renders safe PHP component trees and complete HTML documents. `ServerNode` only permits safe elements, attributes, and escaped text; implement `ServerComponentInterface` for PHP-rendered components. The document renderer embeds the selected mode and JSON-escaped props/state for client startup, plus optional SEO metadata and an ES-module URL:

```php
use Earjon\Http\Response;
use Earjon\Rendering\RenderingMode;
use Earjon\Rendering\ServerComponentInterface;
use Earjon\Rendering\ServerNode;
use Earjon\Rendering\ServerRenderer;

$component = new class implements ServerComponentInterface {
    public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null
    {
        return ServerNode::element('h1', [], [$state['title']]);
    }
};

$renderer = new ServerRenderer();
$body = $renderer->renderComponent($component, [], ['title' => 'Welcome']);
$html = $renderer->renderPage($body, [
    'mode' => RenderingMode::HYBRID,
    'component' => 'WelcomePage',
    'state' => ['title' => 'Welcome'],
    'seo' => ['title' => 'Welcome to EARJON', 'description' => 'Framework documentation'],
    'script' => '/assets/app.js',
]);
$response = Response::html($html);
```

`renderPage()` accepts trusted rendered HTML, such as output from the existing PHP view renderer or `renderComponent()`. Use `CSR` to emit an empty mount root, `SSR` to render only on the server, or `HYBRID` to render server markup and hydrate it. A client module URL may be configured for CSR and hybrid pages, but is rejected for SSR-only pages. The PHP router defaults to SSR and supports fluent per-route configuration via `setRenderingMode(RenderingMode::HYBRID)`; HTML route responses include the `x-earjon-render-mode` header.

For a hybrid route, register the matching native JavaScript component and call `hydrateApp(Component, '#app', { componentName: 'WelcomePage' })`. The client restores the JSON state, checks the rendered tree against server HTML, preserves matching DOM nodes and attaches event handlers. A mismatch triggers a full client render. CSR routes use the same helper and mount client-side; SSR-only routes deliberately refuse client startup. `readHydrationState(root)` is also available for custom startup flows.

Use `lazyComponent()` to defer native module imports and deduplicate concurrent loads:

```js
import { lazyComponent } from './js/core/index.js';

const loadReportsPage = lazyComponent(() => import('./pages/ReportsPage.js'));
const ReportsPage = await loadReportsPage();
```

The browser hydration fixture is `tests/browser/phase6.html`; the PHP-to-browser SSR integration fixture is `tests/browser/phase6-ssr.php`. Serve the project root over HTTP to run either fixture.

## REST APIs and HTTP communication

`Router::apiResource()` registers the standard `index`, `store`, `show`, `update`, and `destroy` controller actions for GET/POST/PUT/PATCH/DELETE. Add `ApiMiddleware` to a route group for JSON `Accept` negotiation and consistent conversion of `HttpException` failures:

```php
use Earjon\Api\ApiMiddleware;
use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Routing\Router;

$api = new ApiResponder();
$router->group('/api/v1', function (Router $router) use ($api): void {
    $router->apiResource('/users', UserApiController::class);
    $router->post('/echo', static function (Request $request) use ($api) {
        return $api->success($request->json());
    });
}, new ApiMiddleware($api));
```

`Request::json()` accepts `application/json` and `+json` media types, decodes the body, and raises typed 400/415 `HttpException`s for malformed or unsupported input. `ApiResponder` produces `{data, meta}` success envelopes, pagination metadata, 201/Location creation responses, 204 no-content responses, and structured JSON errors. Controllers can throw `HttpException` to return a specific status, code, message, and details through the API middleware.

The native JavaScript `ApiClient` wraps the existing `HttpClient`, unwraps success envelopes, and maps structured error envelopes to `ApiError` while retaining the HTTP status and response. For example:

```js
import { ApiClient } from './js/core/index.js';

const api = new ApiClient({ baseURL: `${location.origin}/api/v1/` });
const users = await api.get('users');
```

The API unit coverage is in `tests/Unit/ApiTest.php`; browser-side HTTP communication checks are in `tests/browser/phase7.html`.

## Authentication, authorization, and security

Phase 8 adds session-backed authentication and named authorization policies. Implement `AuthenticatableInterface` and `UserProviderInterface` for the application’s user model and provider, then construct `AuthManager` with those adapters, a `SessionInterface`, and `PasswordHasher`. `NativeSessionManager` configures strict, cookie-only sessions with HttpOnly and SameSite cookies; its secure-cookie default is intended for HTTPS, so local HTTP development must explicitly opt into `secure: false`. `SameSite=None` is rejected unless secure cookies are enabled. Authentication regenerates the session ID on login.

Use `AuthMiddleware` to require an authenticated user and `Authorizer::define()` with `AuthorizationMiddleware` (or `authorize()`) to enforce server-side policies. Authorization is denied when a policy is not registered. Passwords should only be stored as output from `PasswordHasher::hash()`; use `verify()` to check credentials and `needsRehash()` when upgrading stored hashes.

`CsrfTokenManager` issues a session-bound token for forms, and `CsrfMiddleware` requires it in `X-CSRF-Token` for unsafe HTTP methods. `SecurityHeadersMiddleware` adds restrictive defaults while preserving headers explicitly set by the application. `CorsMiddleware` requires an explicit origin allowlist; wildcard origins cannot be combined with credentials. Configure methods and request headers narrowly.

`RateLimitMiddleware` accepts an interchangeable `RateLimitStoreInterface`. The bundled `InMemoryRateLimitStore` is process-local and suitable only for development or single-process deployments; use a shared store for multiple workers or servers. The default identity reads the `client_ip` request attribute and falls back to `anonymous`; only populate that attribute from a trusted proxy-aware server adapter. `Validator` returns declared, validated fields and raises a 422 `ValidationException`; `UploadedFileValidator` verifies PHP upload authenticity, size, and content-detected MIME type rather than trusting the browser-supplied type.

Phase 8 unit coverage is in `tests/Unit/SecurityTest.php`. Configure and compose these middleware with the router for each application; they are not enabled globally by default.

## Cache, events, queues, and file storage

Phase 9 adds a named `CacheManager`, an event dispatcher, a queue manager, and a confined local filesystem adapter. Cache stores implement `CacheStoreInterface`; `FileCacheStore` stores JSON-serializable values with optional TTLs. The cache root should be a private application directory:

```php
use Earjon\Cache\CacheManager;
use Earjon\Cache\FileCacheStore;

$cache = new CacheManager([
    'default' => new FileCacheStore(__DIR__ . '/storage/cache'),
]);
$profile = $cache->remember('profile:42', fn () => ['name' => 'Ada'], 300);
```

`CacheManager` provides `get`, `put`, `has`, `delete`, `clear`, and `remember`; pass a store name as the final argument when selecting a configured non-default store. `EventDispatcher::listen(EventClass::class, $listener, $priority)` registers listeners for an event class, its parent classes, and implemented interfaces. Higher priorities run first; listener exceptions propagate and stop the dispatch.

`QueueManager` dispatches `JobInterface` jobs and can run a bounded number with `work($maxJobs)`. The default `InMemoryQueue` is process-local, non-durable, and does not retry; a job is removed before it runs, and its exception propagates. There is no bundled persistent queue or shared rate-limit adapter. `JobInterface` accepts live PHP objects without a safe serialization/payload contract, so do not persist jobs with PHP serialization. Implement `QueueInterface` and `RateLimitStoreInterface` using a durable queue and shared atomic store before using these features across workers or servers.

`LocalFilesystem` implements `FilesystemInterface` with read, write, size, existence, and delete operations. Paths must be relative to the configured root; traversal, absolute paths, and symbolic-link files are rejected. Keep the storage root writable only by trusted application processes to avoid filesystem races. `CacheServiceProvider`, `EventServiceProvider`, `QueueServiceProvider`, and `FilesystemServiceProvider` register these services with the application container.

Phase 9 unit coverage is in `tests/Unit/InfrastructureTest.php`.

## CLI, project scaffolding, and plugins

The Composer package exposes `bin/earjon`; run it with `php vendor/bin/earjon` on Windows or when the executable shim is unavailable. `list` and `help` show commands. `earjon new <directory>` creates an application scaffold with a front controller, routes, service providers, Composer/NPM manifests, and storage directories. From a project root, `earjon serve` starts PHP’s development server on `127.0.0.1:8000`; use `--host` and `--port` to override it.

The built-in server is for local development only. The generated scaffold is a starting point, not a production deployment configuration; review its database, security middleware, storage permissions, and environment-specific settings before deployment.

### Production deployment checklist

- Configure Apache or Nginx with the generated application's `public/` directory as its only document root and route application requests to `public/index.php`. Never expose the project root, `vendor/`, `.env`, storage, or database files. Do not use `earjon serve` in production.
- Run PHP-FPM or another supported production PHP SAPI with `display_errors=Off` and `log_errors=On`. Protect and rotate the PHP error log; the generated exception boundary returns generic response text and logs exception details server-side.
- Supply secrets through the process environment or a protected deployment secret manager. The scaffold's `.env.example` contains placeholders/defaults only; `.env` is ignored by Git. Set `APP_ENV=production` and review `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` for the chosen engine.
- Enforce HTTPS, configure secure session cookies, explicitly compose authentication/authorization/CSRF/security-header middleware, and only trust client IP headers from known proxies. Configure a shared rate-limit store before using multiple workers.
- Restrict write access to required storage directories, back up databases, test migrations and rollback on the deployed database engine, and configure health checks, process supervision, log retention, and deployment rollback.
- The bundled queue and rate-limit store are process-local. Provide durable/shared adapters for production workloads. No mail subsystem is currently implemented.

The generated bootstrap loads an optional project-root `.env` after Composer autoloading. Existing process variables (and pre-existing `$_ENV`/`$_SERVER` values) take precedence; file values are copied to `getenv()` and `$_ENV`. The parser accepts `KEY=value`, optional `export`, single/double-quoted literal values, and unquoted inline comments. It does not expand variables or process escapes; duplicate keys and malformed entries are rejected. `.env.example` contains only non-secret development defaults, and `.env` is ignored by Git.

Generated database settings use `DB_CONNECTION` (`sqlite`, `mysql`, or `pgsql`) and `DB_DATABASE`; SQLite paths are resolved relative to the project root unless absolute. MySQL/PostgreSQL also accept `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD`. Provide production values through the process environment or a protected deployment secret mechanism, not a committed `.env`. The generated exception boundary always returns generic error text and sends exception details to PHP's error log; configure protected server-side logging and disable PHP error display in production.

`make:controller`, `make:model`, `make:middleware`, `make:component`, `make:migration`, and `make:plugin` generate starter files. Namespaced PHP class generators accept slash-separated subdirectories. Generators refuse to overwrite existing files. `route:list`, `migrate` (including `--rollback --steps=N`), `db:seed`, `cache:clear`, and `test` use the project bootstrap and registered services. Migrations and seeders in the generated project return `MigrationInterface` and `SeederInterface` instances from PHP files under `database/migrations` and `database/seeders`.

Server plugins implement `PluginInterface` (or extend `AbstractPlugin`) and can be installed through `PluginManager` before application boot. The manager delegates registration and boot ordering to the existing `Application` provider lifecycle, rejects conflicting names, and treats repeated installation of the same plugin as idempotent. Console commands implement `CommandInterface` and can be added to a `ConsoleKernel`.

Phase 10 unit coverage is in `tests/Unit/ConsolePluginTest.php`.

## Testing and performance

Phase 11 expands route/event regression coverage and removes repeated work in two dispatch hot paths: the router indexes exact static paths and performs duplicate-shape checks only within the matching route signature; the event dispatcher caches the priority-ordered listeners for each concrete event class and invalidates that cache when listeners are added. Dynamic routes and existing specificity/allow-method semantics remain covered by tests.

Run reproducible, non-gating benchmarks with `php benchmarks/route-dispatch.php [route-count] [iterations]` and `php benchmarks/event-dispatch.php [listener-count] [iterations]`. The scripts report registration/dispatch throughput and peak memory; results are informational because PHP version and host load affect timings. `composer test` runs the PHP regression suite; `npm test` runs the JavaScript unit suite and requires Node.js 20 or newer.

## Documentation and release status

- [Architecture overview](docs/architecture.md)
- [Release checklist](docs/release-checklist.md)
- [Security reporting policy](SECURITY.md)
- [Changelog](CHANGELOG.md)
- [MIT license](LICENSE)
- [Final release audit](docs/release/final-audit.md)
- [Known limitations](docs/release/known-limitations.md)
- [Production readiness assessment](docs/release/production-readiness.md)
- [GitHub publication checklist](docs/release/github-publication-checklist.md)
- [Composer package audit](docs/release/composer-package-audit.md)
- [Installation verification](docs/release/installation-verification.md)
- [Contributing guide](CONTRIBUTING.md)

The PHP and JavaScript browser fixtures under `tests/browser/` are manual integration checks and are not run by the automated CI workflow. See the release checklist before preparing a distributable release.
#   e a r j o n  
 