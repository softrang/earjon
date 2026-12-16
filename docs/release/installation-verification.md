# Installation verification

**Result:** Local development-branch Composer installation passed. Actual GitHub VCS and Packagist installation remain **NOT VERIFIED** because no GitHub remote/repository or published package is available.

## Installation matrix

| Method / check | Status | Result |
| --- | --- | --- |
| Existing source checkout | PASS | `composer validate --no-check-publish` passes. PHP 8.5.13 current suite: 91 tests / 330 assertions, 2 expected database skips. PHP 8.4.28 previously passed 91 / 329; it was unavailable for a rerun after package-name changes. |
| Composer package archive | PASS | The current 143-entry archive was inspected for runtime PHP, CLI, native JS sources, `dist/` assets, docs, license, changelog, and security policy. Development-only and local files are excluded. |
| Clean local VCS consumer | PASS | A temporary Git VCS fixture created from the current filtered package archive resolved as `earjon/earjon:dev-main`. Composer installed it into a clean consumer without copying framework files manually. |
| Installed package autoload and bootstrap | PASS | `Earjon\Application\Application` autoloaded from the consumer's `vendor/autoload.php`; the installed CLI command catalog ran successfully. |
| Installed package CLI | PASS | `php vendor/bin/earjon list` displayed the installed command catalog. |
| Installed package JavaScript files | PASS | The consumer contained `vendor/earjon/earjon/js/core/index.js` and `vendor/earjon/earjon/dist/earjon.js`. |
| Generated application scaffold (dev branch) | PASS | `earjon new` generated an application; with its temporary `earjon/earjon:^1.0` requirement changed to `dev-main` and a temporary local VCS repository configured, Composer installed runtime dependencies and `route:list` booted from the generated project directory. |
| Generated scaffold's default stable constraint | NOT VERIFIED | The unmodified `^1.0` requirement cannot be resolved until a compatible stable tag/package listing exists. The test override is not the final-release installation test. |
| Actual GitHub VCS installation | NOT VERIFIED | The checkout has no Git metadata or remote, public GitHub search returned no `earjon` repository by name, and the intended owner/repository URL was not provided. |
| Packagist metadata readiness | PASS | Local Composer metadata validates under `earjon/earjon`; its exact package endpoint is currently 404. The package is not published. |
| Packagist `composer require` | NOT VERIFIED | No package listing exists to install. A 404 is not a successful installation test or proof of vendor-account ownership. |
| Stable version / release tag | NOT VERIFIED | No explicit Composer version, Git tag, Git history, or stable release exists in this workspace. None was created. |

## Evidence and limits

The local VCS smoke test proves that Composer can install the archive-derived `earjon/earjon` package's `dev-main` branch and generate working autoload/CLI behavior. A generated app also boots its route table when its package requirement is temporarily changed to that branch. These are local fixtures, not the requested installation from the actual EARJON GitHub repository: that repository is not configured or discoverable from this workspace.

The generated project template currently requires `earjon/earjon:^1.0`. It will resolve only when a compatible stable release is available, or when maintainers explicitly configure an appropriate development alias/repository. The default requirement was not weakened or changed to an unreleased development branch.

The maintainer selected `earjon/earjon`; its package endpoint currently returns 404 and search finds no listing. Vendor namespace registration/ownership still needs maintainer confirmation.

## Steps required to complete hosted installation

1. Provide the authorized GitHub organization/user and repository URL.
2. Confirm or register the selected `earjon` Packagist vendor account.
3. Publish/enable the repository and a development branch through the authorized maintainer workflow; do not infer a stable version from Composer's no-Git fallback.
4. In a clean consumer project, configure the actual VCS URL and install the development branch. Verify autoload, CLI, bootstrap, and package assets.
5. After stable-release approval and a compatible tag, test `composer require <confirmed-name>` against Packagist in a second clean consumer.
6. Do not mark the package published or stable until those real hosted tests pass.
