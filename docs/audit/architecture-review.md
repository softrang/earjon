# EARJON Architecture Review

## Audit scope

Audit of the PHP framework core, JavaScript runtime, CLI, tests, configuration, documentation, and Composer/Node scripts. This is a source-level review followed by a local PHP test run; it is not a production deployment or independent penetration test.

## Overall assessment

EARJON has a coherent modular structure and a usable baseline for application bootstrapping, HTTP routing, PDO database access, basic ORM behavior, rendering, infrastructure abstractions, CLI operations, and native JavaScript components. The architecture is not yet enterprise-ready because several advertised subsystems are intentionally basic or missing, and core cross-cutting concerns are not composed consistently.

## What currently works

### Application and container

- `Earjon\Application\Application` provides provider registration, boot ordering, boot guards, and container exposure.
- `Earjon\Container\Container` implements PSR-11 bindings, aliases, instances, singleton resolution, and constructor injection.
- Environment loading, view rendering, exception handling, and service providers have concrete implementations and tests.

### HTTP and routing

- Immutable-style request and response value objects validate methods, paths, headers, and status codes.
- The router supports static and dynamic routes, middleware, route groups, HTTP methods, API resources, 405 responses, and route specificity.
- Middleware can be global, grouped, or route-specific.

### Database

- PDO connection management supports SQLite, MySQL, and PostgreSQL with separate named drivers.
- The query builder uses identifier validation and parameter binding.
- The implementation includes transactions, nested transaction savepoints, migrations, seeders, pagination, basic active-record ORM, soft deletes, and query-listener events.
- SQLite integration is exercised by the test suite.

### Security and infrastructure

- Password hashing, session authentication, authorization abilities, CSRF, CORS, security headers, upload validation, and rate limiting exist.
- Cache, events, queue interfaces, local filesystem, and plugin abstractions exist.
- Unit and integration tests cover the main implemented paths.

### JavaScript and CLI

- The JavaScript engine is modular and includes reactivity, components, DOM rendering, router, HTTP, forms, hydration, and SSR support.
- The CLI has a command kernel and implemented commands for project creation, migration, seeding, serving, cache clearing, route listing, testing, and generators.

## Architectural weaknesses

### High

1. **No unified application runtime composition.**
   Service providers and middleware are opt-in, so applications must manually assemble authentication, security, routing, database, and infrastructure. There is no single lifecycle contract for configuration, error handling, sessions, request parsing, and middleware registration.

   Relevant files: `core/Application/Application.php`, `core/Application/EnvironmentLoader.php`, `core/Http/ExceptionHandler.php`, `core/Routing/MiddlewarePipeline.php`, `core/Console/Generator/ProjectGenerator.php`.

2. **Database subarchitecture is only partial.**
   Query and model behavior are coupled together, dialect differences are implemented mostly as conditional branches, and there is no complete relationship/eager-loading, casting, scope, observer, slow-query, or N+1 architecture.

   Relevant files: `core/Database/Connection.php`, `core/Database/Query/QueryBuilder.php`, `core/Database/ORM/Model.php`, `core/Database/ORM/ModelQuery.php`, `core/Database/Driver/*.php`.

3. **Infrastructure adapters are not production-complete.**
   The queue is process-local and retry/failed-job metadata has been added for in-memory use, but durable adapters are not implemented. Cache provides file storage, tags, and locks; filesystem support is local only. Mail message/SMTP foundations exist but external delivery remains unverified, and Redis/Memcached/database adapters remain absent.

   Relevant files: `core/Queue/InMemoryQueue.php`, `core/Queue/QueueManager.php`, `core/Cache/FileCacheStore.php`, `core/Cache/CacheManager.php`, `core/Storage/LocalFilesystem.php`.

### Medium

1. **Router feature gaps.**
   There are route constraints, named routes, route caching, route URL generation, resource route variants, and custom 404/405 composition APIs are incomplete or absent. The route compiler is only parameter placeholders.

   Relevant files: `core/Routing/Route.php`, `core/Routing/Router.php`.

2. **HTTP/session surface is narrow.**
   Request cookies and uploaded files are not first-class request APIs, and trusted proxy handling is absent.

   Relevant files: `core/Http/Request.php`, `core/Auth/NativeSessionManager.php`, `core/Http/ExceptionHandler.php`.

3. **CLI and help are minimal.**
   Commands lack detailed help/option contracts, progress indicators, interactive prompts, and consistent command type coverage. Project generation is more complete than its public command catalog.

   Relevant files: `core/Console/ConsoleKernel.php`, `core/Console/Command/*.php`, `core/Console/CommandInput.php`.

4. **JavaScript type integration is absent.**
   ES modules and build output exist, but no TypeScript declaration files or a package export map are provided.

   Relevant files: `js/core/*.js`, `package.json`, `scripts/build.mjs`.

## Module status

| Area | Status | Assessment |
|---|---|---|
| PSR-4/autoload | Working | Minimal Composer metadata and current namespace are coherent |
| Container/providers | Working/basic | Lifecycle guards and PSR-11 behavior exist |
| HTTP/router/MVC | Working/basic | Core behavior exists; route and request features are incomplete |
| Database/query builder | Working/basic | Safe parameter binding and dialect classes exist |
| ORM | Partial | Active record and limited relationships/soft delete; many planned features missing |
| Security/auth | Partial | Real primitives exist, but composition and account workflows are incomplete |
| Cache/events | Partial | File cache and event dispatch exist; adapters/tags/subscribers are absent |
| Queue/storage | Partial | Interfaces and basic in-memory/local implementations exist |
| CLI/generator | Working/basic | Main commands exist; several requested command types do not |
| JavaScript runtime | Working/basic | Reactivity/rendering/router/SSR are present; declarations and advanced lifecycle gaps remain |
| Tests | Working with gaps | 91 PHP tests and 11 JavaScript tests were present; native DB and browser automation gaps remain |

## Exact files requiring future review

- `core/Application/Application.php`
- `core/Http/Request.php`
- `core/Routing/Route.php`
- `core/Routing/Router.php`
- `core/Database/Connection.php`
- `core/Database/Query/QueryBuilder.php`
- `core/Database/ORM/Model.php`
- `core/Database/ORM/ModelQuery.php`
- `core/Console/ConsoleKernel.php`
- `core/Console/Command/*.php`
- `core/Queue/InMemoryQueue.php`
- `core/Cache/*.php`
- `core/Auth/*.php`
- `core/Security/*.php`
- `js/core/*.js`
- `package.json`
- `phpunit.xml`
