# Contributing to EARJON

EARJON is currently an unreleased framework project. This guide describes the local development workflow; it does not imply that a public repository or contribution channel is currently available.

## Development requirements

- PHP 8.4 or newer with the extensions needed for the tests
- Composer
- Node.js 20 or newer and npm
- PDO SQLite for the default local database tests

MySQL and PostgreSQL integration tests are opt-in. Use disposable databases and configure them with the `EARJON_TEST_MYSQL_*` and `EARJON_TEST_POSTGRES_*` environment variables. Never use production data or commit credentials.

## Setup and validation

From the framework source checkout:

```sh
composer install --no-interaction
npm ci
composer validate --no-check-publish
composer test
npm test
npm run build
```

Run PHP syntax checks for changed files. The GitHub Actions workflow also checks the PHP matrix, Node.js syntax, and the production build. Browser fixtures in `tests/browser/` require a local HTTP server and are currently manual.

When changing JavaScript source under `js/`, rebuild `dist/` and verify the source and generated bundle together. The Composer distribution requires the checked-in production assets; do not omit `dist/` from a future VCS archive.

## Change expectations

- Preserve existing APIs and tests unless the change intentionally updates their documented contract.
- Add focused tests for new behavior and bug fixes.
- Use prepared statements, safe rendering, and explicit validation for untrusted input.
- Do not add credentials, `.env` files, generated databases, logs, caches, `vendor/`, or `node_modules/`.
- Update public API documentation and relevant release reports when behavior changes.
- Keep package publication and version tags to an authorized maintainer. The package name and GitHub repository owner must be confirmed before a public release workflow is announced.

## Pull requests and security

Once maintainers establish the public GitHub repository, follow its branch, review, and pull-request policy. No repository URL or public contribution channel is configured in this checkout yet.

Do not report suspected vulnerabilities in public discussions. Follow [SECURITY.md](SECURITY.md); a direct private contact must be added by maintainers when the repository and reporting channel are established.
