# Composer package audit

**Audit scope:** local source metadata, package dependency/autoload settings, Composer archive contents, and a temporary consumer installation.  
**Publication status:** not published; no version or release tag was created.

## Findings

| Finding | Status | Evidence |
| --- | --- | --- |
| Selected package identity | PASS | `composer.json` and generated applications now consistently use the maintainer-selected name `earjon/earjon`. |
| Packagist vendor registration | NOT VERIFIED | Exact package endpoints return 404 and public search finds no current listing. Vendor-account ownership/registration must still be confirmed by maintainers. |
| Description, type, and license | PASS | Describes an independent PHP/native-JavaScript framework, type is `library`, license is MIT, and discoverability keywords are set. |
| PHP requirement | PASS | `^8.4` accepts PHP 8.4 and 8.5 while staying within PHP 8.x. PHP 8.4.28 previously passed 91 tests / 329 assertions; after the package-name change, PHP 8.5.13 passed 91 tests / 330 assertions. Two optional database integration tests skipped locally; PHP 8.4 was not available for a final rerun. |
| Runtime dependencies | PASS | `psr/container:^2.0` is the only declared runtime dependency. Database, HTTP, rendering, and JavaScript runtime code do not require additional Composer packages. |
| Development dependencies | PASS | PHPUnit `^11.5` is development-only. `composer.lock` remains for reproducible source development and is excluded from Composer distribution archives. |
| PSR-4 autoloading | PASS | `Earjon\\` maps to `core/`; Composer-generated autoloading resolved the application and routing classes from an installed temporary package. |
| CLI binary | PASS | `bin/earjon` is declared in Composer metadata and ran from the temporary consumer's `vendor/bin/earjon`. |
| Version field | PASS | No hardcoded `version` field exists. Composer's local `1.0.0+no-version-set` inference is not a release version. |
| Composer archive boundaries | PASS | Current archive inspection found 143 entries: runtime PHP, `js/`, `dist/`, CLI, metadata, README, architecture/security/release docs, changelog, and license. Tests, benchmarks, PHPUnit config, npm manifests, build scripts, CI, vendor, node_modules, and local data are excluded. |
| Local development-branch Composer install | PASS | A temporary VCS fixture created from the current filtered package archive installed as `earjon/earjon:dev-main` in a clean consumer. Autoload, CLI, `js/`, and `dist/` were verified. This is not a GitHub installation. |
| Generated application smoke test | PASS (dev override) | The generated scaffold installed against the local VCS fixture after a temporary requirement override to `dev-main`; `route:list` booted from the generated project directory. Its default `^1.0` requirement remains unresolvable until a compatible stable release exists. |
| Composer artifact-repository install | WARNING | Composer's artifact repository requires a package version in the archive manifest. The project intentionally has no hardcoded version, so this is not the selected VCS/Packagist distribution path; the local VCS branch install succeeds without setting a package version. |
| GitHub/Packagist source installation | NOT VERIFIED | No project Git repository/remote or public Packagist package exists. The actual owner/repository URL and package namespace must be confirmed by maintainers. |
| Hosted workflow | NOT VERIFIED | The workflow was inspected locally but not run on GitHub Actions. |

## Distribution contract

The Composer archive intentionally retains:

- `core/` and `bin/` PHP runtime code
- `js/` native JavaScript modules and `dist/` production bundle/source map
- `composer.json`, `README.md`, `LICENSE`, `CHANGELOG.md`, `SECURITY.md`, and docs

It excludes tests, fixtures, benchmarks, PHPUnit settings, npm development manifests/lockfile, JavaScript build scripts, CI configuration, Composer lock data, installed dependencies, environment files, local databases, cache/log/temp data, and storage directories.

The `dist/` files must be present in the GitHub source used by Composer distribution generation. CI building the bundle does not by itself add generated files to a repository; maintainers must verify the VCS archive includes the generated assets before Packagist submission.

## Package identity decision

The maintainer selected `earjon/earjon`; `composer.json`, generated project requirements, docs, and generator tests now use that name. Before publication, confirm/register the Packagist vendor account and supply the actual GitHub repository owner/URL. Do not set a root version in `composer.json`.
