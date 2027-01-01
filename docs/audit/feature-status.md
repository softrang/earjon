# EARJON Feature Status

## Status definitions

- **Implemented:** Concrete code and tests exist.
- **Partial:** Usable primitive or subset exists, but planned behavior is missing.
- **Missing:** No meaningful implementation exists.
- **Not verified:** Implemented or configured but no local evidence proves it works end to end.

## PHP core

| Feature | Status | Evidence |
|---|---|---|
| Application lifecycle/providers | Implemented | `core/Application/Application.php` |
| Container/PSR-11 | Implemented | `core/Container/Container.php` |
| Environment loader/config values | Partial | Loader exists; no rich configuration repository |
| HTTP request/response | Partial | Core types exist; cookies/files/trusted proxies missing |
| Routing/middleware | Partial | Matching, methods, groups, middleware, API resources exist |
| Named routes/constraints/URL generation | Missing | Not exposed by `Route` or `Router` |
| Route cache | Missing | No route cache artifact |
| MVC/views | Implemented | Router dispatch and `core/View/Renderer.php` |
| REST API helpers | Implemented/basic | API middleware/responder exist |
| Query builder | Partial | Select/join/where/update/delete and pagination exist |
| PDO MySQL/PostgreSQL/SQLite | Implemented/SQLite verified | Native MySQL/PostgreSQL not locally verified |
| ORM active record | Partial | Save/delete/refresh/basic timestamps/soft delete |
| Relationships | Implemented/basic | `hasOne`, `hasMany`, `belongsTo`, and `belongsToMany` exist |
| Eager loading | Implemented/basic | `with()` loads named relations and caches them |
| Attribute casting/accessors/mutators/scopes/events/observers | Implemented/basic | Primitive casts, accessors/mutators, local/global scopes, and model observers exist |
| Migrations/seeders | Implemented/basic | Runner and interfaces exist |
| Transactions/savepoints | Implemented/basic | Nested savepoint implementation exists |
| Query logging/slow/N+1 | Partial | Query listener exists; no slow/N+1 diagnostics |
| Developer request/query profiling | Implemented/basic | Request profiler, debug toolbar, query listener, slow and repeated-query detection exist |
| API documentation generation | Implemented/basic | Route metadata can generate OpenAPI 3.0.3 documentation |
| Reusable HTTP testing utilities | Implemented/basic | HTTP test-case helpers and response assertions exist |
| Authentication/session | Partial | Session auth and password hashing exist |
| Password reset/email verification/remember-me/API tokens | Implemented/basic | Single-purpose hashed tokens, remember-me login, and bearer tokens exist |
| RBAC/policies/gates | Implemented/basic | Ability/gate registry, policy objects, and role-permission registry exist |
| CSRF/CORS/security headers/rate limit/upload validation | Implemented/basic | Concrete middleware exists |
| Login attempt protection | Missing | Only generic rate limiting |
| Cache | Implemented/basic | File cache, remember support, tags, and file locks |
| Database/Redis/Memcached cache | Missing | No bundled database/Redis/Memcached adapters |
| Cache tags/locks | Implemented/basic | Cache tag and local file lock implementations exist |
| Queue | Partial | In-memory FIFO queue with delay/priority/retry metadata |
| Durable queue/retries/failures/delay/priority/workers | Partial | In-memory retries/failures/delay/priority exist; durable adapters remain missing |
| Events | Implemented/basic | Listener priorities and interface matching |
| Event subscribers/queued listeners | Implemented/basic | Subscriber interface and queued-listener contract exist |
| Mail | Implemented/basic | Mail message/attachment, array transport, Mailer, and SMTP transport exist |
| Local filesystem | Implemented/basic | Safe local storage API |
| Public/storage abstraction adapters | Partial | Interface and local implementation exist |
| Plugins | Implemented/basic | Plugin interface/manager/service provider |

## CLI

| Command area | Status |
|---|---|
| `earjon new` | Implemented |
| `earjon serve` | Implemented, development only |
| `earjon make:controller/model/middleware/migration/plugin/component` | Implemented subset |
| `earjon make:service/provider/resource` | Missing |
| `earjon migrate` | Implemented |
| `earjon migrate:rollback/status` | Missing |
| `earjon seed` | Implemented |
| `earjon route:list` | Implemented |
| `earjon cache:clear` | Implemented |
| `earjon optimize` | Missing |
| `earjon test` | Implemented |
| Interactive prompts/progress/colored output | Missing |

## JavaScript runtime

| Feature | Status |
|---|---|
| ES modules/build | Implemented |
| Reactive state/computed/watch | Implemented/basic |
| Components/lifecycle/props/events/nested components | Partial |
| Store | Implemented/basic |
| DOM renderer/keyed list/hydration | Partial |
| Virtual DOM optimization | Missing as a justified benchmarked implementation |
| Router and navigation | Implemented/basic |
| Route guards | Missing |
| HTTP/form APIs | Implemented/basic |
| SSR/CSR/hydration | Implemented and browser-fixture checked previously |
| Lazy/dynamic imports | Partial or missing |
| Error handling | Implemented/basic |
| TypeScript declarations | Missing |

## Testing and documentation

- PHP: 113 tests, 426 assertions, 2 native-database skips at the latest local run; unit suite 110 tests / 417 assertions.
- JavaScript: prior run documented 11 tests, but Node.js was unavailable during this audit rerun.
- Browser integration: existing fixture files exist; no new browser run was performed in this audit.
- Documentation: README, architecture, security/release reports exist. Most user-topic documentation requested by the phase plan is absent or incomplete.
