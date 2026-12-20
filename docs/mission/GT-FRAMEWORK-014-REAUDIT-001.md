# GT-FRAMEWORK-014-REAUDIT-001 — independent audit of `gouveatech/assets` 0.1.0

## Retomada

- Audited `384434e` (functional), `55a0110` (distribution), `785725f` (HEAD): 7 real defects found, all fixed with regression tests.
- Fix commits `81b7c3c` and `ca0c1d4`; CI run `50677285833`, 11/11 green. Symlink and junction tests executed (not skipped) on the Windows jobs and the symlink tests on the Ubuntu jobs.
- Verdict: **APROVADO PARA RELEASE** at `ca0c1d4` (plus this report commit). No tag, GitHub Release or Packagist publication was made.

## Findings and fixes

| # | Defect | Evidence | Fix | Regression |
|---|---|---|---|---|
| D1 | `ImportMap` accepted protocol-relative URLs (`//evil.test/a.js`, `///…`) as "same-origin paths", so a cross-origin module could enter the map through the public constructor. | Probe: accepted. | Rejected before the path branch. | `testImportMapRejectsProtocolRelativeUrls` |
| D2 | Windows device-name check looked only at the last extension: `nul.v1.json`, `con.x.json`, `aux.a.b.json` were accepted as manifest names (still the NUL/CON device on Windows). | Probe: accepted. | Stem is the text before the first dot. | `testManifestNamesReservedOnWindowsAreRejectedWithAnyExtensionChain` |
| D3 | Configured directories were only checked with `is_link()`. A trailing separator makes POSIX `lstat()` follow a symlink, and PHP 8.5 on Windows reports an NTFS junction as neither link nor directory (`lstat` mode 0), so a junction was accepted as publication directory and as source root. | Probe on Windows: publisher and compiler root accepted a junction. | New internal `DirectoryGuard` (real directory by `lstat`, trailing separator trimmed) used by publisher, compiler root and `verifyIntegrity()`. | `testWindowsJunctionsAreTreatedLikeSymlinksForConfiguredDirectories` (fails on the old code, passes now); `testSymlinkedPublicationDirectoryIsNotFollowedEvenWithATrailingSeparator` (CI) |
| D4 | The publisher never re-checked its directory after construction, unlike the compiler. | Code review. | Directory identity re-validated before each write and before the manifest replacement. | `testSwappingPublicationDirectoryForASymlinkAfterConstructionWritesNothingThere` (CI), `testPublisherDetectsItsDirectoryBeingReplacedBeforeWriting` |
| D5 | Files were verified only **after** the manifest was replaced, so a failed verification left a manifest pointing at bad files. | Code review. | `verifyIntegrity()` now runs before the manifest replacement. | No deterministic fault-injection seam exists in PHP; covered by review and the existing interruption tests, not by a dedicated test. |
| D6 | The publisher could write a manifest above the 4 MiB limit of `AssetManifest::load()`, which would break the runtime and every later publish. | 8000 assets with 160-character names exceed the limit. | Publication refuses it before writing anything (`AssetManifest::MAX_FILE_BYTES`). | `testPublisherRefusesToPublishAManifestTheLoaderCannotRead` |
| D7 | On Windows, two concurrent publishers could fail with "could not be atomically replaced" because `rename()` onto the manifest fails transiently while the other process replaces it. Exposed by the CI run of the first fix (3 of 5 Windows jobs). | 3 failures in 25 local runs of the concurrency test. | Bounded retry (12 attempts, 5–60 ms back-off). | Existing concurrency test: 0 failures in 40 runs. |

Documentation defect: the README runtime example called `AssetManifest::load()` with its default, which re-hashes every published file on every request. It now uses `load($path, false)` and explains where to verify. SVG/`nosniff`/umask guidance was added to README and SECURITY.

## Verified without defect

- **Architecture:** build (`AssetCompiler`), publication (`AssetPublisher`) and runtime (`AssetManifest`, `AssetUrlResolver`, `ImportMap`, `HtmlAssetRenderer`) are separate; runtime classes never read sources or compile.
- **Filesystem:** traversal, drive/UNC/ADS syntax, control characters, reserved names, symlink escape in files and intermediate directories, special files (lstat before open), size limits, open/read/stat identity checks, no-clobber hard links, conflicting bytes, atomic manifest, interrupted publication keeping the old manifest.
- **Integrity:** SHA-256 and SRI computed over the final (post-minify) bytes; names are digest + extension; identical input gives a byte-identical manifest and no new files; tampered manifests (23 cases: traversal, wrong digest/integrity, type/extension mismatch, case-fold duplicates, cycles, missing dependencies, bad sizes, depth) are rejected.
- **Web:** attributes escaped; `ImportMap` JSON uses `JSON_HEX_*`; nonce restricted to standard Base64; no `unsafe-inline` anywhere; hostile logical names cannot reach HTML.
- **Minify:** with and without the package in an isolated Composer consumer (archive of the exported tree, no symlinks). A module with regex, template literals, ASI, optional chaining, private fields and static blocks produced identical Node output before and after minification; CSS with strings, `calc`, `@layer` and `@container` was preserved. Binary bytes `0x00–0xFF` are preserved by compile and publish.
- **Integration:** the Design System CSS was published through the package and rendered; MVC, HTTP and Design System stay optional (`suggest`, no `require`).

## Quality

`composer validate --strict`, PHP lint, PHPUnit (59 tests, 377 assertions locally; 5 symlink/junction skips on a Windows account that cannot create symlinks), PHPStan max without baseline, `composer audit --locked`, both examples, Code Audit `scan --changed` (0) and `git-meta` (0) all passed. CI run [50677285833](https://github.com/gouveatech/assets/actions/runs/50677285833): 11/11 jobs (PHP 8.1–8.5 on Ubuntu and Windows plus Code Audit). Windows jobs: 59 tests, 0 skipped. Ubuntu jobs: 59 tests, 1 skipped (the Windows-only junction test).

SHAs: audited `384434e` / `55a0110` / `785725f`; fixes `81b7c3c`, `ca0c1d4`; the report commit follows.

## Legitimate limitations (documented, not defects)

- PHP has no portable no-follow, directory-relative file API: a hostile concurrent writer inside the source or publication directory is outside the boundary; the guards only narrow the window.
- Directory entries are not `fsync`ed; after a power loss the previous manifest can reappear but never points at a partial file.
- Hard links are required for no-clobber publication; filesystems without them fail closed.
- Transitive JavaScript imports carry no SRI; SVG and JavaScript are trusted application content; HTTP headers and CDN invalidation belong to the application.
- A tampered or conflicting hashed file blocks publication until an operator removes it; this fail-closed behaviour is intended.

## Verdict

**APROVADO PARA RELEASE.** No open defect remains. Tag, GitHub Release and Packagist publication are outside this mission.
