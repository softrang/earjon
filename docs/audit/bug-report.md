# EARJON Bug Report

## Severity scale

- **Critical:** Direct compromise or data loss.
- **High:** Core behavior frequently fails or permits unsafe production assumptions.
- **Medium:** Real edge-case failure or incomplete public contract.
- **Low:** Maintainability, documentation, diagnostics, or minor consistency issues.

## Findings

### Critical

No critical implementation defect was reproduced in the audited unit suite.

### High

1. **Native MySQL/PostgreSQL integration is not locally verified.**
   The connection and SQL generation exist, but unavailable PDO services or drivers prevented native integration execution. CI is configured but no hosted run is evidenced.

   Files: `core/Database/Driver/MySqlDriver.php`, `core/Database/Driver/PostgreSqlDriver.php`, `tests/Integration/DatabaseDriverIntegrationTest.php`, `.github/workflows/ci.yml`.

2. **The ORM does not implement all relationships and eager-loading APIs implied by the framework brief.**
   `hasMany` and `belongsTo` return lazy queries/objects, while `hasOne`, `belongsToMany`, eager loading, N+1 detection, and relationship integrity are absent.

   Files: `core/Database/ORM/Model.php`, `core/Database/ORM/ModelQuery.php`.

3. **The route and URL API has no named-route constraint or URL-generation contract.**
   Routes can match placeholders but cannot express constraints or generate URLs. Duplicate-signature behavior is robust for exact signatures but incomplete for regex-constrained route families.

   Files: `core/Routing/Route.php`, `core/Routing/Router.php`.

### Medium

1. **No public cookie API or uploaded-file request API.**
   HTTP request handling does not represent cookies or PSR-style uploaded files.

   File: `core/Http/Request.php`.

2. **No response cookie API.**
   Secure cookies are handled only by PHP session configuration.

   File: `core/Http/Response.php`.

3. **Nested transaction depth can be reset incorrectly if a callback throws in a savepoint.**
   The implementation restores the level and rolls back/releases the savepoint, but this behavior needs broader nested exception and mixed-PDO tests across all engines.

   File: `core/Database/Connection.php`.

4. **Model `delete()` does not mark a soft-deleted model as nonexistent and hard-delete behavior does not have a transaction regression test.**
   Soft-deleted and restored model state may remain inconsistent until refresh.

   File: `core/Database/ORM/Model.php`.

5. **Model fill rejects unknown fields even with an empty fillable list.**
   This is intentional mass-assignment protection but may make direct construction of unknown fields unexpectedly strict.

   File: `core/Database/ORM/Model.php`.

6. **File cache JSON entries can contain only JSON-serializable values.**
   The cache contract is not declared to require JSON serialization, but its only store enforces it.

   File: `core/Cache/FileCacheStore.php`.

7. **In-memory queue has no queue failure/worker semantics.**
   It loses jobs after process exit and cannot retry or record failures.

   File: `core/Queue/InMemoryQueue.php`.

8. **CLI command input and help do not provide a complete command contract.**
   Positional and option parsing is basic; command help does not list options or usage.

   Files: `core/Console/ConsoleKernel.php`, `core/Console/CommandInput.php`.

### Low

1. **Documentation is spread across README and release reports but lacks several requested topic guides.**
   Installation, architecture, and release docs exist; getting-started, controllers, middleware, database, ORM, migrations, auth, security, frontend, components, CLI, testing, deployment, and API guides are missing or incomplete.

2. **JavaScript Node tests and build could not be rerun because Node.js was not on PATH.**
   The environment currently exposes PHP only. Existing prior documentation records a passing run, but this audit did not independently rerun JavaScript tests.

3. **No TypeScript declaration package exists.**
   JavaScript consumers receive no type definitions.

4. **Benchmarks do not establish release thresholds.**
   Existing benchmark scripts are informational.

   Files: `benchmarks/*.php`.

## Regressions covered by existing tests

The suite contains 91 PHP tests and 330 assertions locally, including application, container, HTTP, routing, database, ORM, security, infrastructure, console, view, and SSR coverage. Database integration tests skip MySQL and PostgreSQL without local environment variables.
