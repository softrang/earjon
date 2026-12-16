# Release checklist

EARJON is not yet a stable release. Complete this checklist for each proposed release; do not publish from an unverified working tree.

## Source and package metadata

- [ ] Review the final source diff and confirm no generated files, secrets, local databases, caches, or credentials are included.
- [ ] Confirm Packagist vendor account ownership for the selected package name `earjon/earjon`, PSR-4 namespace (`Earjon\`), PHP constraint, license declaration, and CLI binary in `composer.json`.
- [ ] Confirm the intended release version is compatible with the generated application's `earjon/earjon:^1.0` requirement. Update the scaffold and documentation together if the initial release uses a different major version.
- [ ] Ensure the root `LICENSE` and `CHANGELOG.md` match the release contents.
- [ ] Inspect a generated Composer archive; confirm it contains PHP runtime code, JavaScript sources and `dist/` assets, installation documentation, license, changelog, and security policy, while excluding tests, benchmarks, `vendor/`, `node_modules/`, npm development manifests, build scripts, local environment files, caches, logs, and databases.
- [ ] Verify `earjon new` output can install against the actual Composer repository/tag intended for release. Generated apps currently require `earjon/earjon:^1.0`.

## Automated validation

- [ ] Run `composer validate --no-check-publish`.
- [ ] Run `composer install --no-interaction` from a clean checkout, then `composer test`.
- [ ] Run PHP syntax checks on framework, CLI, and test files.
- [ ] With Node.js 20 or newer, run `npm test`.
- [ ] Run both informational benchmarks and retain their environment details when publishing performance claims.
- [ ] Check the CI workflow is green for all configured PHP and Node.js versions.

## Integration and security review

- [ ] Run browser fixtures in a supported browser using a local HTTP server; these fixtures are not part of automated CI.
- [ ] Verify SQLite end-to-end. Where supported environments are available, also test MySQL and PostgreSQL against real services and their PDO drivers.
- [ ] Exercise the generated app's routes, migrations, cache, storage, and CLI commands.
- [ ] Review production configuration: HTTPS, trusted proxy handling, session/cookie settings, CSRF, authorization, CORS allowlists, rate-limit storage, database credentials, storage permissions, and web-server document root.
- [ ] Confirm generated `.env.example` is secret-free and document the generated bootstrap's `.env` parsing and process-environment precedence.
- [ ] Confirm the packaged `dist/` assets are built from the same commit as the JavaScript source and are present in the VCS archive.
- [ ] Confirm in-memory queue and rate-limit adapters are not represented as durable or multi-worker production services.
- [ ] Review the README and architecture guide for API accuracy, limitations, and runnable examples.
- [ ] Verify the actual GitHub VCS installation and Packagist installation separately; an archive/path install is not evidence that either hosted source resolves.

## Publication

- [ ] Update the changelog with the exact release version and date.
- [ ] Create and verify a signed or otherwise authenticated version tag according to the project's hosting policy.
- [ ] Publish the Composer package only after the tagged archive and generated-project install have been verified.
- [ ] Attach release notes and identify supported PHP, database-driver, browser, and Node.js versions.
- [ ] Record known limitations and the security vulnerability reporting channel in the release announcement.
- [ ] Do not claim a package listing or stable release until Packagist publication and the intended version tag are independently verified.
