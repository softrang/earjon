# EARJON architecture

EARJON is organized as a PHP framework core with an independent, dependency-free JavaScript ES-module engine. The PHP package uses the `Earjon\` PSR-4 namespace and keeps framework services under `core/`. The frontend engine is exposed from `js/core/index.js`.

## Phase 2 application and HTTP contracts

- `Application` exposes a `ConfigurationRepository`, provider lifecycle hooks, and one-shot termination callbacks.
- `EnvironmentLoader` remains responsible for loading `.env`-style values without overriding process environment variables.
- `LoggerInterface` and `ErrorLogLogger` provide an application-facing exception logging contract for `ExceptionHandler`.
- `Request` provides immutable attributes, headers, query parameters, cookies, server parameters, uploaded-file entries, client IP, and secure-protocol state.
- `TrustedProxy` only accepts forwarded client IP and protocol values when the immediate peer is in a configured trusted IP/CIDR range.
- `Response` can attach secure `Cookie` objects and expose serialized `Set-Cookie` values.
- Uploaded files are represented by `UploadedFile`; applications must use the framework storage or upload-validation APIs before moving untrusted content.

## Request and application lifecycle

1. `Application` creates the dependency container, registers service providers, then boots them. Providers register bindings before boot hooks run.
2. The public front controller constructs an HTTP `Request` and dispatches it to the router.
3. The router matches the HTTP method and path, runs global/group/route middleware, and dispatches the action. Controller dependencies are resolved from the container.
4. Route actions return a `Response`. A configured view renderer or server renderer can produce HTML; API middleware and responders can produce JSON responses.
5. The front controller sends the response status, headers, and body.

The framework does not impose a single global application bootstrap or automatically enable every subsystem. Application code composes the required service providers and middleware.

## Module map

| Area | Location | Main responsibility |
| --- | --- | --- |
| Application and DI | `core/Application/`, `core/Container/` | Provider lifecycle and dependency resolution |
| HTTP and routing | `core/Http/`, `core/Routing/` | Request/response values, route matching, middleware, action dispatch |
| Views and rendering | `core/View/`, `core/Rendering/` | PHP templates, safe server nodes, SSR modes and hydration data |
| APIs | `core/Api/` | JSON negotiation, response envelopes, API errors |
| Data | `core/Database/` | PDO connections, dialects, query builder, basic ORM, migrations and seeders |
| Security | `core/Auth/`, `core/Security/`, `core/Validation/` | Authentication adapters, policies, middleware and input validation |
| Infrastructure | `core/Cache/`, `core/Events/`, `core/Queue/`, `core/Storage/` | Replaceable cache, event, queue and filesystem services |
| Extensibility and CLI | `core/Plugin/`, `core/Console/`, `bin/` | Plugin lifecycle, project/code generators and command-line operations |
| JavaScript engine | `js/core/` | Components, reactive state, rendering, routing, HTTP, forms and hydration |

## Extension points

- Implement `ServiceProviderInterface` to register application services.
- Bind interfaces to adapters through the container when the service supports replacement.
- Implement `MiddlewareInterface` to add request processing.
- Implement the database driver, cache store, queue, filesystem, authentication, and user-provider interfaces to integrate alternate infrastructure.
- Implement `PluginInterface` to register plugin services and boot behavior.
- Build frontend components with `defineComponent()` and `h()`; use the application plugin and component registry APIs to extend the JavaScript runtime.

Consult the examples and API notes in the [main README](../README.md); this overview describes composition rather than replacing per-class API documentation.

## Scope and known limitations

- The PHP development server command is for local use, not production hosting.
- Generated apps include a basic bootstrap and development settings; they are not a complete production deployment or environment-management solution.
- Generated applications load an optional root `.env` with the dependency-free `EnvironmentLoader`. Existing process variables take precedence; the loader supports simple `KEY=value` syntax and does not expand variables or process escapes.
- The bundled queue and rate-limit stores are in-memory and process-local. They are not durable or shared across workers.
- PostgreSQL and MySQL drivers are implemented, but native driver integration must be tested in an environment with the corresponding PDO extensions and database services. Local verification may cover only SQLite and generated SQL.
- Frontend browser fixtures are manual integration checks. Automated JavaScript unit tests require Node.js 20 or newer.
- The framework is unreleased; see the [release checklist](release-checklist.md) for remaining publication validation.
