# GT-FRAMEWORK-014 — Assets

## Retomada

- Implemented and locally verified deterministic compilation, content-addressed publication, manifest validation, URL/ImportMap rendering, and optional Minify integration.
- The candidate keeps build, publication, and runtime resolution explicit; there is no request-time build or mandatory frontend runtime.
- Functional implementation: `384434e2db94c0f72948de7fd5716ed72c7db107`; distribution export correction: `55a0110497c5315f312250f3c23e70d07a045d77`; archive-consumer evidence: `c44246d26319717381e9a06207e017c9d5ad5b75`.
- GitHub Actions run `50674932669` passed all 11 jobs, including PHP 8.1–8.5 on Ubuntu and Windows and Code Audit; local Windows cannot create symlinks, but the matrix passed.
- Next: verify the report commit's CI and release the governance reservation. No tag, GitHub Release, or Packagist publication is in scope.

## Scope and architecture

The package is independent, MIT licensed, and requires PHP `>=8.1 <8.6`. It has no mandatory GouveaTech dependency. `gouveatech/minify:^0.1.2` is optional and only used through `MinifyAdapter`; MVC, HTTP, and Design System are application integrations documented with Composer suggestions.

`AssetCatalog` validates names and dependency order. `AssetCompiler` reads declared files under one trusted root, enforces per-file and aggregate limits, optionally minifies CSS/JavaScript, and calculates SHA-256 and SRI from the final bytes. `AssetPublisher` validates the full manifest first, creates immutable content-addressed files through same-directory temporary files and no-clobber hard links, then atomically replaces the manifest. `AssetManifest`, `AssetUrlResolver`, `ImportMap`, and `HtmlAssetRenderer` serve runtime resolution without running a build.

The manifest is independent of checkout paths and deterministic across catalog registration order. Binary image/font bytes are preserved. A failed compile cannot publish a partial generation; a publication failure leaves the old manifest current. A failed later asset can leave an unreferenced immutable file, but cannot replace the manifest with an incomplete generation.

## Security and browser policy

The implementation rejects unsafe source paths, Windows ADS/device-name cases, traversal, symlinks, unsafe manifest names, malformed manifest metadata, dependency cycles, invalid URL prefixes, invalid UTF-8 URL data, and ImportMap injection. File handles and path identities are checked before and after reads. Content-addressed targets are never replaced with conflicting bytes. Publication uses a hard link for atomic no-clobber creation and fails closed when the output filesystem does not support hard links.

Stylesheets and module entry scripts remain external and carry SRI; the library does not attach integrity metadata to every transitive JavaScript import. ImportMaps are emitted as inline JSON metadata with a required standard Base64 CSP nonce; external module tags accept the same nonce when the consumer's `script-src` requires it. The docs do not recommend `unsafe-inline`. SVG and JavaScript are passed through as trusted application content and are not sanitized by the library.

PHP does not provide portable directory-handle-relative no-follow operations on every supported platform. The source and publication directories must remain owned and writable only by the application/release process. That boundary is documented in `SECURITY.md`, `ARCHITECTURE.md`, and `THREAT-MODEL.md`.

## Local verification

- PHP 8.5.13 on Windows.
- `composer validate --strict`: passed.
- `composer audit --locked`: passed; no advisories.
- PHP lint: passed.
- PHPUnit: 22 tests, 196 assertions, 3 symlink tests skipped because this local Windows process cannot create symlinks.
- PHPStan maximum, without baseline: passed with no errors.
- Standard and minified examples: passed.
- Distribution consumer: `git archive` produced 41 entries with tests, scripts, CI, lock, and mission report excluded. Composer mirrored the exported archive into an isolated consumer's `vendor` directory without symlinking; strict validation, PSR-4 autoload, and the distributed standard example passed. The Minify adapter is covered by the package suite and minified example.
- GouveaTech Code Audit `scan --changed`: 0 findings.

## CI and release boundary

The workflow covers PHP 8.1, 8.2, 8.3, 8.4, and 8.5 on Ubuntu and Windows, plus Code Audit content and commit-metadata jobs. GitHub Actions run [50674932669](https://github.com/gouveatech/assets/actions/runs/50674932669), for commit `c44246d26319717381e9a06207e017c9d5ad5b75`, completed successfully: **11/11 jobs green**. This includes the three symlink regression cases on the CI platforms that support creating symlinks.

The functional candidate is `384434e2db94c0f72948de7fd5716ed72c7db107`; `55a0110497c5315f312250f3c23e70d07a045d77` fixes Composer distribution exclusions; `c44246d26319717381e9a06207e017c9d5ad5b75` records successful verification of the exported archive in an isolated consumer. The report-only commit follows these candidate commits.

**Verdict: CANDIDATE PRONTO PARA AUDITORIA.** The code and distribution checks passed locally and the published CI matrix is green. The temporary consumer used the exported Git archive through Composer mirroring, not Packagist, because publication is expressly outside this mission.

This mission does not create a tag or GitHub Release and does not publish to Packagist.
