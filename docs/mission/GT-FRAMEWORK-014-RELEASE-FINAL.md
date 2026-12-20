# GT-FRAMEWORK-014-RELEASE-FINAL — Assets v0.1.0

## Retomada

- Candidate audited at `9bef60260eb4fedf1d11c645c04d667c4f00fa26`; release-preparation commit `60612f4fc1724417aa537f0e49581ed4b50948da` changes only `CHANGELOG.md`.
- Annotated tag `v0.1.0` and public GitHub Release point to the release-preparation commit; release CI is green.
- Fresh Packagist metadata does not contain `gouveatech/assets` or `gouveatech/design-system`; no Packagist consumer or public integration was claimed.
- Next: owner registration/indexing for both packages, then resume the Packagist-only consumer and integration checks.

## Release state

**GitHub release published; public homologation blocked pending Packagist indexing.** The required final verdict `APROVADO, PUBLICADO E HOMOLOGADO` is not asserted because no Packagist-only install or real integration could run.

- Repository: <https://github.com/gouveatech/assets>
- Functional audited SHA: `9bef60260eb4fedf1d11c645c04d667c4f00fa26`
- Audit fixes retained: `81b7c3c` and `ca0c1d4`.
- Release-preparation SHA: `60612f4fc1724417aa537f0e49581ed4b50948da` (CHANGELOG only).
- Annotated tag: `v0.1.0`, tagger Angelo Gouvea, targeting `60612f4fc1724417aa537f0e49581ed4b50948da`.
- GitHub Release: <https://github.com/gouveatech/assets/releases/tag/v0.1.0>, published by `angelogouvea-lab`, stable and not a draft.
- No prior tag was moved or replaced.

## Package and distribution checks

- Composer metadata: PHP `>=8.1 <8.6`, MIT, PSR-4 `GouveaTech\\Assets\\` => `src/`, stable minimum stability, and only PHP as a runtime requirement. Minify is optional/build-time; MVC, HTTP, and Design System are suggestions, not dependencies.
- The `git archive` listing includes runtime source, `composer.json`, LICENSE, README, security documents, API/integration/AI documentation, and both examples. `.gitattributes` excludes tests, benchmarks, CI, development scripts, lockfile, PHPStan config, PHPUnit config, and mission reports.
- Local `composer check`: strict validation, PHP lint, PHPStan maximum, audit, standard example, and minified example passed. The audit reported no advisories.
- PHPUnit on local PHP 8.5.13: 59 tests, 377 assertions; five symlink/junction tests skipped because this local Windows identity cannot create those links.
- CI for the audited SHA: [50677621314 — 11/11 green](https://github.com/gouveatech/assets/actions/runs/50677621314). Windows job logs show 59 tests and zero skips; Ubuntu logs show 59 tests with one Windows-only junction test skipped.
- CI for the release-preparation commit: [50687573546 — 11/11 green](https://github.com/gouveatech/assets/actions/runs/50687573546), PHP 8.1–8.5 on Ubuntu and Windows plus Code Audit and git-meta.
- Code Audit `scan --changed` and `git-meta` reported zero findings. The release changelog commit used the authorized Angelo Gouvea identity.

## Packagist and integration status

On 2026-12-20, `composer show --all gouveatech/assets` returned `Package "gouveatech/assets" not found` using a fresh isolated Composer home/cache. A second fresh metadata check returned the same for `gouveatech/design-system`. Therefore:

- No stable `gouveatech/assets:^0.1.0` Packagist install was possible.
- Packagist source/dist references, installed version, autoload in a public consumer, and public consumer functional checks remain unverified.
- The requested Assets + Design System + Minify + MVC + HTTP integration was not run; using a local archive or VCS repository would not satisfy the mission.
- Packagist currently lists stable `gouveatech/minify v0.1.2`, `gouveatech/mvc v0.1.0`, and `gouveatech/http v0.1.0`. Design System has a stable GitHub `v0.1.0` tag and release, but its package is not indexed on Packagist.

Owner action required:

1. Submit <https://github.com/gouveatech/assets> at <https://packagist.org/packages/submit> and confirm `v0.1.0` is indexed.
2. Submit <https://github.com/gouveatech/design-system> at the same Packagist page and confirm its stable `v0.1.0` is indexed.
3. Resume the Packagist-only Assets install and the requested real integration after both are available.

## Environment note

The installed Composer binary emitted a warning that it is outdated; the required commands completed successfully, and the release CI matrix passed. No environment-level Composer update was made in this mission.
