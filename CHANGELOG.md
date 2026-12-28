# Changelog

## 0.2.2 - 2026-12-28

- `LICENSE` now names this release among the versions it applies to. The license terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## 0.2.1 - 2026-12-28

- Correct the README Composer constraint so a fresh install selects the source-available 0.2 release.

## 0.2.0 - 2026-12-27

- Apply the approved GouveaTech source-available license terms. The published v0.1.0 release remains under its original terms.
- No PHP API or runtime requirements changed.

## 0.1.0 - 2026-12-20

- First stable release of the PHP-first asset pipeline: explicit asset catalogs, deterministic SHA-256 filenames and SRI, validated manifests, atomic publication, runtime URL resolution, and native ES module ImportMaps.
- Optional build-time CSS and JavaScript minification through `gouveatech/minify`; no required frontend runtime or framework.
- Hardened ImportMap URL and Windows manifest-name validation, symlink/junction checks for configured directories, publication revalidation, manifest-size limits, and bounded retries for transient Windows replacement failures.
- Added PHP examples and guidance for CSP nonces, immutable caching, SVG delivery, deployment, and the security boundaries consumers must enforce.
