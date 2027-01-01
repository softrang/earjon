# EARJON

### Independent Full-Stack Framework for PHP & Native JavaScript

**EARJON** is an independent full-stack framework built with PHP and native JavaScript ES modules. It provides a unified development foundation for building modern web applications with server-side rendering, client-side rendering, hydration, REST APIs, database management, authentication, and application infrastructure.

EARJON combines a structured PHP backend with a dependency-free JavaScript frontend engine, offering developers flexibility, performance, and control over their application architecture.

---

## Table of Contents

- [Overview](#overview)
- [Key Features](#key-features)
- [Requirements](#requirements)
- [Project Status](#project-status)
- [Installation](#installation)
- [Getting Started](#getting-started)
- [Application Core](#application-core)
- [Dependency Container](#dependency-container)
- [Routing and MVC](#routing-and-mvc)
- [Database and ORM](#database-and-orm)
- [JavaScript Engine](#javascript-engine)
- [SSR, CSR and Hydration](#ssr-csr-and-hydration)
- [REST API](#rest-api)
- [Authentication and Security](#authentication-and-security)
- [Cache, Events, Queues and Storage](#cache-events-queues-and-storage)
- [CLI and Project Scaffolding](#cli-and-project-scaffolding)
- [Plugin System](#plugin-system)
- [Testing and Performance](#testing-and-performance)
- [Production Deployment](#production-deployment)
- [Documentation](#documentation)
- [Known Limitations](#known-limitations)
- [License](#license)

---

## Overview

EARJON is designed to provide a complete application development foundation without requiring a separate JavaScript runtime framework.

Its architecture combines:

- PHP 8.4+ application infrastructure.
- Native JavaScript ES modules.
- Dependency injection and service providers.
- MVC-oriented routing and controller dispatch.
- Database abstraction and ORM.
- Server-side and client-side rendering.
- RESTful API development.
- Authentication and authorization.
- Application security middleware.
- Caching, events, queues, and file storage.
- CLI tools and project scaffolding.

The framework supports multiple rendering strategies, allowing developers to choose the rendering approach that best suits their applications.

## Key Features

| Feature | Description |
|---|---|
| Application Core | Structured application lifecycle and service providers |
| Dependency Container | PSR-11-compatible dependency resolution |
| Routing | HTTP routing, middleware and controller dispatch |
| MVC | Controllers and PHP-based view rendering |
| Database | SQLite, MySQL and PostgreSQL support |
| Query Builder | Fluent and parameterized SQL queries |
| ORM | Active Record models and relationships |
| JavaScript Engine | Native ES modules and reactive components |
| SSR / CSR | Server-side and client-side rendering |
| Hydration | Server-rendered markup hydration |
| REST API | JSON responses and resource controllers |
| Authentication | Session-backed authentication |
| Authorization | Named policies and middleware |
| Security | CSRF, CORS, validation and security headers |
| Cache | Named cache stores and TTL support |
| Events | Event dispatcher with listener priorities |
| Queues | Job dispatching and queue workers |
| Filesystem | Confined local filesystem storage |
| CLI | Application scaffolding and code generators |
| Plugins | Extensible server-side plugin architecture |
| Testing | PHP and JavaScript test suites |

---

## Requirements

Before working with EARJON, ensure that your development environment meets the following requirements.

- **PHP:** 8.4 or newer.
- **Composer:** Required for dependency management and autoloading.
- **PDO:** Required for database connectivity.
- **PDO Drivers:** `pdo_sqlite`, `pdo_mysql`, or `pdo_pgsql`, depending on the configured database.
- **Node.js:** 20 or newer.
- **npm:** Required for JavaScript development dependencies, testing and frontend builds.

Node.js and npm are development-time requirements for running JavaScript tests and building the frontend engine. The framework does not require npm packages at application runtime.

---

## Project Status

<badge color="warning">Pre-release / Unreleased</badge>

EARJON is currently an unreleased framework project.

Its APIs and package availability are not yet covered by a stable release commitment.

The selected Composer package name is:

```text
earjon/earjon
```

The framework's intended repository and distribution information should be verified against the official GitHub and Packagist publication status before installation.

### Installation Availability

The following command is the intended installation method after a compatible package release becomes available:

```bash
composer require earjon/earjon
```

Generated applications currently require:

```json
{
    "require": {
        "earjon/earjon": "^1.0"
    }
}
```

This version constraint will only resolve when a compatible stable release is published or an appropriate development VCS repository is configured.

---

## Installation

### 1. Clone the Source Repository

If you have access to the EARJON source repository:

```bash
git clone https://github.com/softrang/earjon.git
```

Navigate into the project directory:

```bash
cd earjon
```

### 2. Install PHP Dependencies

```bash
composer install --no-interaction
```

### 3. Install JavaScript Dependencies

```bash
npm ci
```

### 4. Run the Test Suites

PHP tests:

```bash
composer test
```

JavaScript tests:

```bash
npm test
```

### 5. Build the JavaScript Engine

```bash
npm run build
```

The browser-targeted ESM distribution is generated at:

```text
dist/
├── earjon.js
└── earjon.js.map
```

The build bundles the framework's JavaScript engine, not an application-specific entry point. Applications must provide their own startup module.

---

## Getting Started

After installing EARJON in an application, initialize the application using its core application class.

```php
<?php

declare(strict_types=1);

use Earjon\Application\Application;

$application = new Application();

$application->boot();
```

The application lifecycle supports service provider registration before booting.

For development, the framework CLI can be accessed using:

```bash
php bin/earjon list
```

When installed through Composer in another application:

```bash
php vendor/bin/earjon list
```

---

## Application Core

EARJON provides an application core responsible for managing the application lifecycle and service registration.

Applications can register service providers to organize their dependencies and initialization logic.

```php
<?php

use Earjon\Application\Application;
use Earjon\Application\ServiceProviderInterface;
use Earjon\Container\ContainerInterface;

final class AppServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(
            Clock::class,
            SystemClock::class
        );
    }

    public function boot(ContainerInterface $container): void
    {
        // Initialize services after registration.
    }
}

$application = new Application();

$application->register(AppServiceProvider::class);

$application->boot();

$clock = $application->container()->get(Clock::class);
```

### Service Provider Lifecycle

EARJON follows a structured provider lifecycle:

1. Register application service providers.
2. Register dependencies and bindings.
3. Boot providers after registration is complete.
4. Resolve application services through the container.

Booting is idempotent. If a provider boot hook throws an exception, the exception is propagated. A subsequent retry skips providers that have already completed successfully.

---

## Dependency Container

EARJON includes a PSR-11-compatible dependency container.

Supported capabilities include:

- Transient service bindings.
- Shared singleton bindings.
- Prebuilt service instances.
- Automatic constructor dependency injection.
- Explicit runtime constructor parameters through `make()`.

Constructor parameters without a class type or default value must be provided explicitly.

---

## Routing and MVC

EARJON provides an HTTP routing system with controller dispatch, middleware support and PHP view rendering.

### Register the Routing Provider

```php
<?php

use Earjon\Application\Application;
use Earjon\Http\Request;
use Earjon\Routing\Router;
use Earjon\Routing\RoutingServiceProvider;

$application = new Application();

$application->register(RoutingServiceProvider::class);

$application->boot();

$router = $application->container()->get(Router::class);

$router->get('/users/{id}', [UserController::class, 'show']);

$response = $router->dispatch(
    Request::create('GET', '/users/42')
);
```

### Routing Features

- Common HTTP methods.
- Named path parameters.
- Nested route groups.
- Route prefixes.
- Controller-based dispatch.
- Dependency injection into controllers.
- Global, group and route middleware.
- 404 and 405 HTTP responses.
- Route parameter handling.

Route actions receive the request first, followed by path parameters in declaration order, and must return an EARJON `Response`.

Middleware implements:

```php
Earjon\Routing\MiddlewareInterface
```

### PHP View Rendering

EARJON provides `Earjon\View\Renderer` for rendering PHP templates.

Features include:

- Trusted views directory configuration.
- Dot and slash notation for view names.
- Layout support.
- Dynamic data passing.
- Explicit output escaping.

Example:

```php
$renderer->render(
    'users.profile',
    ['user' => $user],
    'layouts.app'
);
```

Escape dynamic content using:

```php
$this->escape($value);
```

Templates are PHP files and should only contain application-controlled code.

---

## Database and ORM

EARJON includes a PDO-based database layer supporting multiple database engines.

### Supported Databases

| Database | Driver |
|---|---|
| SQLite | `sqlite` |
| MySQL | `mysql` |
| PostgreSQL | `pgsql` / `postgres` |

### Database Configuration

Register the database service provider:

```php
<?php

use Earjon\Application\Application;
use Earjon\Database\ConnectionManager;
use Earjon\Database\DatabaseServiceProvider;

$application = new Application();

$application->register(
    new DatabaseServiceProvider([
        'primary' => [
            'driver' => 'sqlite',
            'database' => __DIR__ . '/earjon.sqlite',
        ],
    ], 'primary')
);

$application->boot();

$database = $application->container()
    ->get(ConnectionManager::class)
    ->connection();
```

### Query Builder

EARJON provides a fluent query builder.

```php
$users = $database->table('users')
    ->where('active', true)
    ->orderBy('id')
    ->paginate(1, 25);
```

### Database Security

- SQL values use bound parameters.
- Table and column identifiers are validated and quoted according to the database dialect.
- Unbounded `update()` operations are rejected without a `where()` condition.
- Unbounded `delete()` operations are rejected without a `where()` condition.

### Schema Builder and Migrations

`SchemaBuilder` provides portable table creation helpers.

Migrations implement:

```php
MigrationInterface
```

Each migration provides:

```php
up()
down()
```

Execute migrations through:

```php
MigrationRunner::migrate()
MigrationRunner::rollback()
```

Migration methods receive a database connection for additional driver-specific DDL.

### Database Seeders

Implement:

```php
SeederInterface
```

Seeders execute through `SeederRunner` and each seeder runs within a transaction.

### ORM

EARJON includes a basic Active Record ORM.

Models extend:

```php
Earjon\Database\ORM\Model
```

Example:

```php
<?php

use Earjon\Database\ORM\Model;

final class User extends Model
{
    protected static ?string $table = 'users';

    protected static array $fillable = [
        'name',
        'email',
    ];
}
```

Supported ORM capabilities include:

- Model queries.
- Fillable attributes.
- Timestamps.
- Soft deletes.
- `hasMany()` relationships.
- `belongsTo()` relationships.
- Pagination.

Database connections can also register `QueryExecuted` listeners for SQL execution timing and row counts.

---

## JavaScript Engine

EARJON includes a dependency-free frontend engine built with native JavaScript ES modules.

The engine is available from:

```text
js/core/index.js
```

### Core Capabilities

- Reactive state management.
- Reactive scheduling.
- Component definitions.
- Component lifecycle hooks.
- Safe DOM rendering.
- Event delegation.
- Component registry.
- Application plugins.
- Provided application services.
- Browser history routing.
- HTTP client.
- Form serialization.
- Form validation.
- Configurable error handlers.

### Example: Create a Component

```javascript
import {
    createApp,
    defineComponent,
    h
} from './js/core/index.js';

const Counter = defineComponent({
    setup() {
        return {
            count: 0
        };
    },

    render({ state }) {
        return h(
            'button',
            {
                onClick: () => state.count++,
            },
            `Count ${state.count}`
        );
    },
});

createApp(Counter).mount('#app');
```

### Rendering Security

EARJON's JavaScript rendering engine is designed with safe DOM handling.

- `h()` renders text as text nodes.
- Inline event attributes are not accepted.
- Unsafe URL schemes are rejected.
- Scripts and stylesheets are not accepted as ordinary rendered elements.
- Raw HTML properties are not accepted.
- Event handling uses vnode event properties such as `onClick`.

The `html` tagged template supports safe dynamic text and primitive attributes while rejecting unsafe URLs and executable or embedded elements.

Client-side rendering does not replace server-side input validation.

### Build Distribution

Run:

```bash
npm ci
npm run build
```

Output:

```text
dist/earjon.js
dist/earjon.js.map
```

The generated bundle is intended for browser applications and does not automatically mount an application.

---

## SSR, CSR and Hydration

EARJON supports multiple rendering strategies through its PHP rendering system and native JavaScript engine.

### Supported Rendering Modes

| Mode | Description |
|---|---|
| SSR | Server-side rendering |
| CSR | Client-side rendering |
| HYBRID | Server rendering with client hydration |

### Server-Side Rendering

EARJON provides:

```php
Earjon\Rendering\ServerRenderer
```

Server-rendered components implement:

```php
ServerComponentInterface
```

Example:

```php
<?php

use Earjon\Http\Response;
use Earjon\Rendering\RenderingMode;
use Earjon\Rendering\ServerComponentInterface;
use Earjon\Rendering\ServerNode;
use Earjon\Rendering\ServerRenderer;

$component = new class implements ServerComponentInterface {

    public function render(
        array $props,
        array $state
    ): ServerNode|string|int|float|bool|array|null {
        return ServerNode::element(
            'h1',
            [],
            [$state['title']]
        );
    }
};

$renderer = new ServerRenderer();

$body = $renderer->renderComponent(
    $component,
    [],
    ['title' => 'Welcome']
);

$html = $renderer->renderPage($body, [
    'mode' => RenderingMode::HYBRID,
    'component' => 'WelcomePage',
    'state' => ['title' => 'Welcome'],
    'seo' => [
        'title' => 'Welcome to EARJON',
        'description' => 'Framework documentation',
    ],
    'script' => '/assets/app.js',
]);

$response = Response::html($html);
```

### Rendering Behaviour

- **CSR:** Generates an empty client mount root.
- **SSR:** Renders HTML on the server.
- **HYBRID:** Renders server markup and hydrates it on the client.

The PHP router defaults to SSR and supports fluent per-route rendering configuration:

```php
setRenderingMode(RenderingMode::HYBRID)
```

HTML route responses include:

```text
x-earjon-render-mode
```

### Client Hydration

For hybrid routes, register the corresponding JavaScript component and hydrate the server-rendered markup:

```javascript
hydrateApp(
    Component,
    '#app',
    {
        componentName: 'WelcomePage'
    }
);
```

Hydration restores JSON state, checks the rendered component tree against the server markup, preserves matching DOM nodes and attaches event handlers.

If a mismatch occurs, EARJON performs a full client-side render.

### Lazy Components

The JavaScript engine also supports lazy component loading:

```javascript
import { lazyComponent } from './js/core/index.js';

const loadReportsPage = lazyComponent(
    () => import('./pages/ReportsPage.js')
);

const ReportsPage = await loadReportsPage();
```

Concurrent component loads are deduplicated.

---

## REST API

EARJON provides REST API development capabilities through its routing and API components.

### API Resource Routing

`Router::apiResource()` registers standard resource actions:

| HTTP Method | Action |
|---|---|
| GET | index |
| POST | store |
| GET | show |
| PUT / PATCH | update |
| DELETE | destroy |

### API Example

```php
<?php

use Earjon\Api\ApiMiddleware;
use Earjon\Api\ApiResponder;
use Earjon\Http\Request;
use Earjon\Routing\Router;

$api = new ApiResponder();

$router->group(
    '/api/v1',
    function (Router $router) use ($api): void {

        $router->apiResource(
            '/users',
            UserApiController::class
        );

        $router->post('/echo', static function (
            Request $request
        ) use ($api) {

            return $api->success($request->json());
        });

    },
    new ApiMiddleware($api)
);
```

### API Features

- JSON request handling.
- JSON response envelopes.
- Resource controllers.
- Pagination metadata.
- Structured error responses.
- HTTP status handling.
- Creation responses with 201 and Location headers.
- 204 no-content responses.
- Typed HTTP exceptions.

`Request::json()` supports `application/json` and `+json` media types.

Malformed or unsupported request content produces typed 400 or 415 HTTP exceptions.

### JavaScript API Client

EARJON includes a native JavaScript `ApiClient`.

```javascript
import { ApiClient } from './js/core/index.js';

const api = new ApiClient({
    baseURL: `${location.origin}/api/v1/`
});

const users = await api.get('users');
```

The client unwraps successful API envelopes and converts structured error responses into `ApiError` instances while preserving HTTP status and response information.

---

## Authentication and Security

EARJON provides session-backed authentication, authorization policies and security middleware.

### Authentication

Authentication uses:

- `AuthManager`
- `AuthenticatableInterface`
- `UserProviderInterface`
- `SessionInterface`
- `PasswordHasher`
- `NativeSessionManager`

`NativeSessionManager` supports strict, cookie-only sessions with HttpOnly and SameSite cookie configuration.

Authentication regenerates the session ID after login.

The secure-cookie default is intended for HTTPS. Local HTTP development must explicitly configure:

```php
secure: false
```

`SameSite=None` is rejected unless secure cookies are enabled.

### Authorization

EARJON supports named authorization policies through:

```php
Authorizer::define()
```

Use `AuthorizationMiddleware` or `authorize()` to enforce application policies.

Unregistered authorization policies are denied by default.

### Password Security

Use:

```php
PasswordHasher::hash()
PasswordHasher::verify()
PasswordHasher::needsRehash()
```

Passwords should only be stored as output from the password hashing system.

### CSRF Protection

EARJON provides:

```php
CsrfTokenManager
CsrfMiddleware
```

Unsafe HTTP methods require a session-bound CSRF token in:

```text
X-CSRF-Token
```

### Additional Security Features

- Security response headers.
- CORS origin allowlists.
- Rate limiting.
- Request validation.
- Uploaded file validation.
- Trusted proxy-aware client IP handling.
- Production-safe exception responses.

### Important Security Considerations

The bundled `InMemoryRateLimitStore` is process-local and suitable only for development or single-process deployments.

Multiple workers or servers require a shared rate-limit store.

The default rate-limit identity reads the `client_ip` request attribute and falls back to `anonymous`. Populate this attribute only through a trusted proxy-aware server adapter.

`UploadedFileValidator` verifies PHP upload authenticity, file size and content-detected MIME type instead of trusting browser-supplied MIME information.

Security middleware must be explicitly configured and composed with the application router. These protections are not automatically enabled globally.

---

## Cache, Events, Queues and Storage

EARJON provides application infrastructure components for caching, event dispatching, job execution and local file storage.

### Cache

EARJON provides:

- `CacheManager`
- `CacheStoreInterface`
- `FileCacheStore`

Example:

```php
<?php

use Earjon\Cache\CacheManager;
use Earjon\Cache\FileCacheStore;

$cache = new CacheManager([
    'default' => new FileCacheStore(
        __DIR__ . '/storage/cache'
    ),
]);

$profile = $cache->remember(
    'profile:42',
    fn () => ['name' => 'Ada'],
    300
);
```

Supported cache operations:

```text
get()
put()
has()
delete()
clear()
remember()
```

Cache stores can be selected by name when multiple stores are configured.

### Events

EARJON includes an event dispatcher supporting:

- Event class listeners.
- Parent class listeners.
- Interface listeners.
- Listener priorities.
- Cached priority-ordered listener resolution.

Higher-priority listeners execute first.

Listener exceptions propagate and stop event dispatch.

### Queues

EARJON provides:

```php
QueueManager
JobInterface
QueueInterface
InMemoryQueue
```

Jobs can be dispatched and processed through:

```php
$queue->work($maxJobs);
```

The default in-memory queue is:

- Process-local.
- Non-durable.
- Without automatic retries.
- Not suitable for persistent production workloads.

Jobs are removed before execution, and job exceptions propagate.

The current `JobInterface` accepts live PHP objects without a safe serialization/payload contract. Do not persist jobs using PHP serialization.

Production applications should implement a durable queue adapter.

### Filesystem

EARJON provides:

```php
LocalFilesystem
FilesystemInterface
```

Supported operations include:

- Read.
- Write.
- File size.
- Existence checks.
- Delete.

The local filesystem adapter confines paths to the configured root and rejects traversal, absolute paths and symbolic-link files.

Keep storage directories writable only by trusted application processes.

---

## CLI and Project Scaffolding

EARJON includes a command-line interface for application development and framework management.

### Available Commands

```bash
php bin/earjon list
```

When installed through Composer:

```bash
php vendor/bin/earjon list
```

### Create a New Application

```bash
earjon new my-app
```

The project generator creates an application scaffold containing:

- Front controller.
- Application routes.
- Service providers.
- Composer manifest.
- NPM manifest.
- Storage directories.
- Environment configuration.
- Database configuration.

The generated project is a starting point and should be reviewed before production deployment.

### Development Server

Start the development server:

```bash
earjon serve
```

Default address:

```text
http://127.0.0.1:8000
```

Custom host and port can be configured using:

```bash
earjon serve --host=127.0.0.1 --port=8080
```

**Important:** The built-in PHP server is intended exclusively for local development. It must not be used as a production web server.

### Code Generators

EARJON provides the following generators:

```bash
earjon make:controller
earjon make:model
earjon make:middleware
earjon make:component
earjon make:migration
earjon make:plugin
```

Namespaced PHP class generators support slash-separated subdirectories.

Generators refuse to overwrite existing files.

### Application Management Commands

```bash
earjon route:list

earjon migrate

earjon migrate --rollback --steps=1

earjon db:seed

earjon cache:clear

earjon test
```

Migrations and seeders are loaded from:

```text
database/
├── migrations/
└── seeders/
```

Generated migration and seeder files return `MigrationInterface` and `SeederInterface` instances.

---

## Plugin System

EARJON provides a server-side plugin architecture for extending application functionality.

Plugins implement:

```php
PluginInterface
```

Alternatively, developers can extend:

```php
AbstractPlugin
```

Plugins are installed through:

```php
PluginManager
```

The plugin manager:

- Registers plugins before application boot.
- Uses the existing service provider lifecycle.
- Rejects conflicting plugin names.
- Supports idempotent repeated installation.
- Maintains provider registration and boot ordering.

Console commands can also be extended by implementing:

```php
CommandInterface
```

Commands can be registered with the application's `ConsoleKernel`.

---

## Testing and Performance

EARJON includes PHP and JavaScript test suites.

### PHP Tests

```bash
composer test
```

### JavaScript Tests

```bash
npm test
```

JavaScript tests require Node.js 20 or newer.

### Browser Integration Tests

Browser integration fixtures are available under:

```text
tests/browser/
```

Important fixtures include:

```text
tests/browser/phase5.html
tests/browser/phase6.html
tests/browser/phase6-ssr.php
tests/browser/phase7.html
```

These fixtures manually test browser rendering, component lifecycle, navigation, forms, HTTP communication, SSR integration and hydration.

Serve the project root over HTTP and open the relevant fixture in a modern browser.

Browser integration fixtures are manual checks and are not automatically executed by the CI workflow.

### Performance Benchmarks

EARJON includes informational benchmarks for routing and event dispatch.

Route benchmark:

```bash
php benchmarks/route-dispatch.php [route-count] [iterations]
```

Event benchmark:

```bash
php benchmarks/event-dispatch.php [listener-count] [iterations]
```

Benchmark output includes registration throughput, dispatch throughput and peak memory usage.

Results are informational and depend on PHP version and host environment.

---

## Production Deployment

EARJON applications should be deployed using a production web server and an appropriate PHP runtime.

### Production Checklist

- Configure Apache or Nginx.
- Set the application's `public/` directory as the document root.
- Route application requests through `public/index.php`.
- Never expose the project root, `vendor/`, `.env`, storage or database files.
- Use PHP-FPM or another supported production PHP SAPI.
- Set `display_errors=Off`.
- Set `log_errors=On`.
- Protect and rotate server-side error logs.
- Enforce HTTPS.
- Enable secure session cookies.
- Configure authentication, authorization, CSRF and security-header middleware.
- Configure trusted proxy handling.
- Use shared rate-limit storage for multiple workers.
- Restrict write permissions on storage directories.
- Back up application databases.
- Test migrations and rollback operations.
- Configure health checks and process supervision.
- Establish log retention and deployment rollback procedures.

### Environment Configuration

The generated application loads an optional project-root `.env` file after Composer autoloading.

Existing process environment variables and pre-existing `$_ENV` / `$_SERVER` values take precedence.

The parser supports:

- `KEY=value`.
- Optional `export`.
- Single-quoted values.
- Double-quoted literal values.
- Unquoted inline comments.

Variable expansion and escape processing are not supported.

Duplicate keys and malformed entries are rejected.

The `.env.example` file contains development placeholders and defaults only. Actual `.env` files must never be committed to Git.

### Database Environment Variables

```env
APP_ENV=production

DB_CONNECTION=mysql
DB_DATABASE=application_database
DB_HOST=127.0.0.1
DB_PORT=3306
DB_USERNAME=application_user
DB_PASSWORD=your_secure_password
```

SQLite, MySQL and PostgreSQL configurations are supported.

SQLite paths are resolved relative to the project root unless an absolute path is provided.

Use protected deployment secrets or process environment variables for production credentials.

### Production Infrastructure Limitations

The bundled queue and rate-limit implementations are process-local.

Production applications requiring persistent background jobs or multiple workers must provide durable queue and shared rate-limit adapters.

Mail message, attachment, array transport, and SMTP transport foundations are implemented. SMTP delivery still requires server-specific configuration and integration testing.

---

## Documentation

Additional technical documentation and project policies are available in the repository.

| Document | Description |
|---|---|
| [Architecture Overview](docs/architecture.md) | Framework architecture and design |
| [Installation](docs/installation.md) | Source checkout and Composer installation |
| [Getting Started](docs/getting-started.md) | Create and run an EARJON application |
| [Routing](docs/routing.md) | Routes, parameters, groups and middleware |
| [Controllers](docs/controllers.md) | Controller dispatch and dependencies |
| [Middleware](docs/middleware.md) | Custom middleware implementation |
| [Database](docs/database.md) | Connections and query builder |
| [ORM](docs/orm.md) | Models, relationships and scopes |
| [Migrations](docs/migrations.md) | Migration and rollback operations |
| [Authentication](docs/authentication.md) | Sessions, recovery and API tokens |
| [Security](docs/security.md) | Security middleware and authorization |
| [Frontend Runtime](docs/frontend-runtime.md) | Components, reactivity and hydration |
| [Components](docs/components.md) | Component definitions and lifecycle |
| [CLI](docs/cli.md) | Command catalog and generators |
| [Testing](docs/testing.md) | Unit, integration and quality commands |
| [Deployment](docs/deployment.md) | Web-server and production boundaries |
| [API](docs/api.md) | API response and documentation tools |
| [Infrastructure](docs/infrastructure.md) | Queue, cache, mail, storage and events |
| [Developer Tools](docs/developer-tools.md) | Profiling, debugging and testing helpers |
| [Changelog](CHANGELOG.md) | Project changes and development history |
| [Release Checklist](docs/release-checklist.md) | Release preparation requirements |
| [Security Policy](SECURITY.md) | Security reporting guidelines |
| [Final Release Audit](docs/release/final-audit.md) | Final technical audit |
| [Known Limitations](docs/release/known-limitations.md) | Current limitations |
| [Production Readiness](docs/release/production-readiness.md) | Production readiness assessment |
| [GitHub Publication Checklist](docs/release/github-publication-checklist.md) | Repository publication requirements |
| [Composer Package Audit](docs/release/composer-package-audit.md) | Composer distribution review |
| [Installation Verification](docs/release/installation-verification.md) | Installation verification results |
| [Contributing Guide](CONTRIBUTING.md) | Contribution guidelines |

---

## Known Limitations

EARJON is actively evolving. The following limitations should be considered before adopting it for production applications.

1. The framework is currently unreleased and has no stable API commitment.
2. PostgreSQL native execution has not been fully verified in the local development environment.
3. Browser integration fixtures require manual execution.
4. The default queue implementation is in-memory and non-durable.
5. The default rate-limit store is process-local.
6. Persistent queue and shared rate-limit adapters must be implemented separately.
7. The mail subsystem is implemented as adapter foundations; real SMTP delivery requires integration verification.
8. Production deployment requires explicit security middleware configuration.
9. The generated application scaffold requires environment-specific production configuration.

Refer to the [Known Limitations](docs/release/known-limitations.md) document for additional technical details.

---

## License

EARJON is intended to be distributed under the **MIT License**.

See the [LICENSE](LICENSE) file for the complete license terms.

---

## Development Philosophy

EARJON aims to provide developers with a flexible and independent full-stack development environment built around PHP and native JavaScript.

Its design emphasizes:

- Simplicity without sacrificing architectural structure.
- Native JavaScript without frontend runtime dependencies.
- Flexible server-side and client-side rendering.
- Extensible application infrastructure.
- Secure application development practices.
- Developer-friendly CLI tooling.
- Clear separation of application responsibilities.

**EARJON — An Independent Full-Stack Framework for PHP and Native JavaScript.**