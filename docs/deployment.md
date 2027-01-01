# Deployment

EARJON is not production-ready until the release gates in `docs/release-checklist.md` are verified.

## Web server

For a generated application, serve only `public/` and route application requests to `public/index.php`.

- Do not expose the project root, `vendor/`, `.env`, storage, logs, or SQLite files.
- Use Apache/Nginx with PHP-FPM or another production web server.
- Do not use `earjon serve` as a production server.

## Configuration and secrets

The generated bootstrap reads process environment variables and an optional project `.env` file. Process variables take precedence; the loader does not interpolate variables or decode escapes.

Configure database credentials and secrets outside source control.

## HTTP security

Compose middleware explicitly for:

- HTTPS and secure cookies
- Trusted proxies
- CSRF
- Authorization
- Security headers/CSP
- CORS
- Rate limiting

## Errors and logs

Set `display_errors=Off`, use generic client responses, and retain detailed exception logs in protected server storage with rotation and monitoring.

## Infrastructure

- In-memory queue and rate-limit adapters are process-local.
- External workers require durable queue implementations.
- Shared/multi-worker rate limiting requires a shared store.
- The bundled mail implementation requires SMTP server testing and transport-specific configuration.

## Database operations

Back up data, test migrations and rollbacks against the real database engine, and exercise application-specific schema changes before deployment.
