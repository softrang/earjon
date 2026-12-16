# GitHub publication checklist and plan

EARJON is not currently a Git repository and has no configured remote. This document is a preparation plan and verification record; it does not authorize or perform repository creation, pushing, tagging, or publication.

## Audit findings

| Area | Status | Evidence |
| --- | --- | --- |
| Existing repository / remote | FAILED | The working directory contains no `.git`; `git rev-parse` and `git remote -v` fail. |
| Public GitHub repository discovery | NOT VERIFIED | GitHub repository search for `earjon` in the repository name returned no results. The intended owner and repository URL were not provided. |
| Packagist package `earjon/earjon` | WARNING | The maintainer selected this name; exact package endpoints return 404 and search shows no listing. Vendor-account ownership/registration still requires confirmation. |
| Current Composer identity | PASS | `composer.json` is named `earjon/earjon`, type `library`, MIT, PHP `^8.4`, runtime dependency `psr/container:^2.0`, PSR-4 `Earjon\\` to `core/`, and CLI binary `bin/earjon`. No explicit version is set. |
| Composer metadata | PASS | `composer validate --no-check-publish` passes. Without Git metadata, Composer infers `1.0.0+no-version-set`; this is not a release. |
| PHP runtime and package source | PASS | Current source and generated application APIs use `Earjon\\`; PHP 8.4/8.5 tests have passed in the prior remediation. |
| JavaScript distribution | PASS | The package has native ES-module sources in `js/` and production assets in `dist/`; `npm run build` creates the ESM bundle and source map. |
| Current archive hygiene | PASS | Updated `.gitattributes`; the generated archive retains PHP/JS runtime, `dist/`, CLI, metadata, docs, license, changelog, and security policy while excluding tests, benchmarks, PHPUnit/npm/build tooling, CI, and local data. |
| GitHub contribution guide | PASS | `CONTRIBUTING.md` now documents development setup, testing, asset builds, secret hygiene, and the absence of an established public contribution channel. |
| License / changelog / security policy | WARNING | MIT license and unreleased changelog exist. `SECURITY.md` has no direct contact because there is no project repository or maintainer channel yet. |
| CI workflow coverage | PASS (static) | `.github/workflows/ci.yml` defines PHP 8.4/8.5, SQLite/MySQL/PostgreSQL PDO extensions and database services, Composer validation, PHP syntax/tests, plus Node 20 install, syntax, JavaScript tests, and production build. |
| Workflow syntax / hosted execution | NOT VERIFIED | No local YAML/actionlint parser was available, and no hosted GitHub Actions run can occur without a repository remote. |
| Temporary local VCS consumer install | PASS | A clean consumer resolved a `dev-main` package from a temporary local Git fixture created from the filtered package archive. Autoload, router bootstrap, CLI, `js/`, and `dist/` assets passed checks. |
| Generated scaffold runtime | PASS (dev override) | The generated application installed against that temporary `dev-main` fixture and `route:list` booted. Its default `^1.0` requirement awaits an actual compatible stable release. |
| Actual GitHub VCS consumer install | NOT VERIFIED | No actual project URL or GitHub remote exists. The local fixture is not the requested actual GitHub installation. |
| Packagist consumer install | NOT VERIFIED | The package is not published. No Packagist install is claimed. |

## Prioritized preparation plan

1. **Confirm namespace registration and repository ownership.** The selected package identity is now `earjon/earjon`; public Packagist search shows no existing listing, but maintainers still need to confirm or register the vendor account and provide the GitHub owner/repository URL. The package metadata, generated-project requirement, and docs now agree on the selected name.
2. **PASS — Restrict Composer archive contents.** Retain `core/`, `bin/`, `js/`, `dist/`, installation documentation, license, changelog, and security policy. Exclude tests/fixtures, benchmarks, PHPUnit configuration, npm development manifests/lockfile, build scripts, CI files, local environment files, caches, logs, and databases. Archive inspection confirms the boundary.
3. **PASS — Prepare maintainer-facing and consumer-facing docs.** Added contribution instructions, clarified that the package is unreleased, documented source-checkout testing separately from Composer consumption, and updated stale dotenv/archive statements.
4. **PARTIAL — Verify installation without overstating evidence.** A clean temporary consumer installed the package from a temporary local VCS branch and verified Composer autoloading, CLI, router bootstrap, and JavaScript runtime assets. Keep actual GitHub VCS installation blocked until an owner/repository URL exists; keep Packagist installation blocked until publication.
5. **Gate the first stable release.** Require maintainer-owned GitHub repository, confirmed package namespace, clean reviewed commit, green hosted CI including database services, complete security contact, reproducible tagged archive and consumer install, and a documented support/version policy. Do not create a tag or publish as part of this preparation.

## Publication checklist

### GitHub repository (maintainer action required)

- [ ] Confirm the GitHub organization/user and repository slug; create the repository outside this task.
- [ ] Initialize or upload reviewed source history, configure the remote, branch protection, issue settings, and security reporting.
- [ ] Confirm `CONTRIBUTING.md`, `SECURITY.md`, README, license, changelog, and all CI checks are visible in the repository.
- [ ] Trigger the workflow on the hosted repository and retain a successful run. Local results are not hosted CI evidence.
- [ ] Do not push or create a release tag without explicit authorization.

### Composer / Packagist (maintainer action required)

- [ ] Confirm/register maintainer ownership of the `earjon` Packagist vendor namespace.
- [ ] Add the actual repository URL to Packagist only after the package identity and default branch are confirmed.
- [ ] Verify Packagist metadata, auto-update/webhook configuration, and the published package's source/dist references.
- [ ] Run `composer require` from a clean consumer project against the actual Packagist listing.
- [ ] Publish a stable version only after the stable-release gates above pass.

### Stable-release requirements

- [ ] Package name, owner, namespace, and generated-app constraint agree.
- [ ] Changelog has a dated release entry and the supported PHP/database/Node/browser matrix is stated.
- [ ] PHP 8.4/8.5, JavaScript tests/build, syntax, Composer validation, and available native database integrations pass in hosted CI.
- [ ] Composer archive contains runtime source/assets/docs and excludes development or local data.
- [ ] Clean consumer installation verifies PHP autoloading, CLI startup, application bootstrap, and JavaScript assets.
- [ ] Production deployment/security review and reachable private vulnerability-reporting contact are documented.
- [ ] Version tag and Packagist publication are created by an authorized maintainer after approval; neither is performed by this checklist.
