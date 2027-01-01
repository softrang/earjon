# EARJON Improvement Roadmap

## Implementation order

### 1. Stabilize verification and baseline

- Rerun the JavaScript tests/build with Node.js available.
- Run native MySQL/PostgreSQL integration tests with service containers.
- Record PHP 8.4 and 8.5 matrix results in a hosted CI run.
- Add a database-state cleanup suite that runs migrations and nested transactions across all engines.
- Add missing PHPUnit coverage for response cookies, request uploads, trusted proxy policy, and HTTP edge cases.

### 2. Complete core application and HTTP contracts

- Create an application lifecycle/configuration contract rather than expanding `Application` into an unrelated service registry.
- Add a configuration repository and environment abstraction.
- Add cookies, uploaded files, client IP, trusted proxy, and forwarded protocol APIs.
- Separate exception rendering/logging further from request dispatch.
- Document application composition and middleware registration explicitly.

### 3. Finish routing

- Add route names and URL generation.
- Add parameter constraints and route constraint validation.
- Add resource route variants and route middleware aliases.
- Add route caching and cache invalidation.
- Add explicit 404/405 handlers and test precedence.

### 4. Improve database and ORM

- Separate dialect SQL generation into complete dialect classes.
- Add `hasOne`, `belongsToMany`, eager loading, and lazy relationship caching.
- Add attribute casting, accessors, mutators, local/global scopes, model events, and observers.
- Add slow-query and N+1 diagnostics behind opt-in listeners.
- Strengthen nested transactions and savepoint tests across SQLite, MySQL, and PostgreSQL.
- Add direct tests for identifier validation and parameter binding.

### 5. Complete authentication and authorization

- Add login attempt protection and shared rate-limit adapters.
- Add password reset and email verification.
- Add remember-me and API-token authentication as separate, threat-modeled systems.
- Add RBAC storage, policies, gates, and policy discovery.
- Add security events and an audit listener contract.
- Provide session cookie policy and trusted proxy configuration.

### 6. Implement infrastructure

- Add database and Redis queue adapters only after retry/failure semantics are designed.
- Add delayed jobs, priority, timeout, failed jobs, and worker shutdown behavior.
- Add Redis/Memcached cache adapters, cache tags, and atomic locks.
- Add mail transport interfaces and SMTP, HTML/text, attachment, and template implementations.
- Keep filesystem local support and add a storage adapter contract for cloud providers.
- Add event subscribers and queued listener dispatch.

### 7. Upgrade CLI and developer tools

- Add missing generator commands and detailed help.
- Add migration rollback/status.
- Add optimize/cache warmup behavior.
- Add interactive input and colored output with non-TTY fallbacks.
- Add progress reporting and cross-platform process handling.
- Add debug toolbar/request/query profilers and API documentation tooling only after runtime contracts stabilize.

### 8. Stabilize JavaScript runtime

- Add route guards and complete lifecycle semantics.
- Improve keyed list rendering and hydration consistency.
- Add lazy component/dynamic import behavior with explicit error handling.
- Benchmark virtual DOM complexity before implementation.
- Add `.d.ts` declarations and package export metadata.
- Add SSR/browser automated tests to the CI workflow.

### 9. Complete documentation

Create or update the topic guides listed in the project brief:

- `docs/installation.md`
- `docs/getting-started.md`
- `docs/routing.md`
- `docs/controllers.md`
- `docs/middleware.md`
- `docs/database.md`
- `docs/orm.md`
- `docs/migrations.md`
- `docs/authentication.md`
- `docs/security.md`
- `docs/frontend-runtime.md`
- `docs/components.md`
- `docs/cli.md`
- `docs/testing.md`
- `docs/deployment.md`
- `docs/api.md`

Documentation must match tested APIs and clearly label development-only features.

## Release gates

Do not mark EARJON production-ready until:

1. PHP 8.4 and 8.5 matrix tests pass in hosted CI.
2. Native MySQL and PostgreSQL integration tests pass.
3. JavaScript tests/build and browser fixtures pass in CI.
4. Security middleware composition and deployment configuration are tested.
5. Durable infrastructure limits are documented or implemented.
6. No critical/high security or data-loss findings remain.
7. Package installation, repository provenance, release tags, and publication are verified.
