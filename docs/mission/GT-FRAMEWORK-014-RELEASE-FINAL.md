# GT-FRAMEWORK-014-RELEASE-FINAL - Assets v0.1.0

## Retomada

- Assets v0.1.0 is indexed and installed from Packagist ZIP dist; source/dist match 60612f4fc1724417aa537f0e49581ed4b50948da.
- Design System v0.1.0 is indexed and installed publicly; source/dist match 45a6d4da64e77125ddcca7bd4794ea10091c497f.
- The 59-test suite, distributed examples, and synthetic HTTP + MVC integration passed against public installed runtimes.
- The two pending proofs were completed on GitHub Actions (mission GT-FRAMEWORK-014-HOMOLOGACAO-FINAL-002, below): live `composer audit --locked` clean, and 597 real-Chrome checks green on Ubuntu. The earlier blocked state is superseded; it is kept in this report as the first-pass record.

## Release

**First pass (Windows runner): GitHub release published; public dist and synthetic runtime integration verified; final homologation incomplete.** Superseded by the final homologation section below.

- Repository: https://github.com/gouveatech/assets
- Functional audited SHA: 9bef60260eb4fedf1d11c645c04d667c4f00fa26
- Audit corrections retained: 81b7c3c and ca0c1d4.
- Release-preparation SHA: 60612f4fc1724417aa537f0e49581ed4b50948da; CHANGELOG only.
- Annotated tag v0.1.0 targets that SHA; no existing tag was moved.
- GitHub Release: https://github.com/gouveatech/assets/releases/tag/v0.1.0
- Packagist: https://packagist.org/packages/gouveatech/assets

## Public Composer consumer

An isolated temporary consumer installed only stable Packagist ZIP dist packages. No path/VCS repository, alias, or minimum-stability override was used; Composer preferred dist. composer validate --strict passed.

| Package | Version | source/dist ref | Install |
|---|---|---|---|
| gouveatech/assets | v0.1.0 | 60612f4fc1724417aa537f0e49581ed4b50948da | ZIP dist |
| gouveatech/design-system | v0.1.0 | 45a6d4da64e77125ddcca7bd4794ea10091c497f | ZIP dist |
| gouveatech/minify | v0.1.2 | 7d2b2fe8c7245e65c9c098caf30f70cb75210d3d | ZIP dist |
| gouveatech/mvc | v0.1.0 | 2ffd4d3ca38def00668e1c0c5ff09bd64bae400c | ZIP dist |
| gouveatech/http | v0.1.0 | caa27f3def185970f5f816efff54e8eaab0c6091 | ZIP dist |
| gouveatech/core | v0.1.0 | e03116a64232126ba6fedffca6709a9e9142c47c | ZIP dist, transitive |

Every lock source/dist reference matched and installed.json reported dist. PHPUnit ran the complete 59-test Assets suite with the consumer vendor autoloader: 377 assertions and five local Windows symlink/junction skips because this runner identity cannot create links. CI [50677621314 - 11/11 green](https://github.com/gouveatech/assets/actions/runs/50677621314) had no skips on Windows and one Windows-only junction skip on Ubuntu. Both distributed standard and minified examples passed from vendor.

composer audit --locked could not reach Packagist advisories because the configured local proxy refused the connection. composer audit --locked --ignore-unreachable returned no advisories from available local data; this is not a successful live audit and is not recorded as clean.

## Public integration

A temporary PHP application used only installed public packages. It generated Design System CSS with ThemeSet, TenantTheme, and CssRenderer; Assets compiled and published it with optional Minify; MVC rendered pages; Core HTTP provider and HTTP Kernel served HTML, CSS, and modules over controlled loopback.

- Foundation CSS bytes matched SHA-256 d50674b24e3aa597fb48768932eba3aff872ff366b8a051b67be06b374d609ba and SRI sha256-1QZ0sk46pZf7SHaJMuujr/hy/zZrigUbZ74Gs3TWCbo=.
- Runtime manifest rehash passed. Served CSS/modules matched manifest bytes, MIME types, SRI, immutable cache headers, and nosniff.
- A second build changed a content-addressed URL, retained the old immutable file, and updated the manifest. Publication completed with a valid manifest and no temporary files.
- ImportMap, module delivery, CSS/JS minification, light/dark markers, and separate alpha/beta tenant stylesheets passed. Each tenant page referenced only its own scoped override.
- Both pages returned HTTP 200 through HTTP Kernel and MVC. CSP used default-src 'none', same-origin external CSS/scripts, one unpredictable nonce for ImportMap and module script, and no unsafe-inline.

The integrated page was not validated in a browser. Chrome and Edge headless failed to start in this Windows runner because Crashpad/IPC returned access denied (Win32 error 5). This is an environment limitation, not proof of a browser defect or successful responsive validation. Claudinho's independent Design System report records its package browser checks at 1920, 1440, 1366, 1280, 1024, 768, and 390 px across 42 combinations with no horizontal overflow; that evidence does not validate this integrated page.

## Quality, audit, and verdict (first pass, superseded below)

- composer validate --strict: passed in public consumer.
- composer audit --locked: blocked by unreachable remote advisory endpoint; offline fallback cannot establish current status.
- Assets suite and distributed examples: passed as stated above.
- Public loopback integration passed for manifest, hash/SRI, ImportMap, minification, publication completion, cache busting, MVC render, HTTP delivery, CSP, and tenant asset isolation.
- Code Audit on changed content: zero findings. Prior git metadata audit had zero findings; final report commit will be checked before push.
- No Assets product defect was identified. Remaining blocks are verification limits of this runner, not a known defect deferred under policy 6A.

## Credential handling

The earlier exposed credential was a GitHub OAuth token. This mission did not print or query its value and did not verify or assume that it was rotated.

## Final homologation (GT-FRAMEWORK-014-HOMOLOGACAO-FINAL-002)

The functional audit was not reopened and no distributed code changed: the `v0.1.0` tag, the release and the Packagist dist are untouched. The two pending proofs ran on GitHub Actions, Ubuntu, from workflow `.github/workflows/homologation.yml` (commit `06b1ee59d94728b083bb2085a4240438b58ed65f`, run [50695752205](https://github.com/gouveatech/assets/actions/runs/50695752205), 3/3 jobs green; the regular CI run [50695752175](https://github.com/gouveatech/assets/actions/runs/50695752175) stayed 11/11). The fixture lives in `homologation/browser/` and is `export-ignore`d, so it is not in the Composer archive.

### 1. Live Composer advisory audit

- Environment: `ubuntu-latest`, PHP 8.5, Composer 2.11.4, direct internet access to Packagist; no `--ignore-unreachable`.
- Reachability proof: `GET https://packagist.org/api/security-advisories/?packages[]=...` returned HTTP 200 with real data. For the six GouveaTech packages the list is empty; for `nyholm/psr7` it lists `PKSA-8ds9-sp96-ghmb` (GHSA-wjfc-pgfp-pv9c, affects `<1.6.1`).
- `composer audit --locked`: "No security vulnerability advisories found." for the Assets lock and for the fixture lock. The locked `nyholm/psr7` is 1.8.3, outside the affected range, which is why the advisory that the service does return is correctly not applied.
- Locked packages: assets 0.1.0, design-system 0.1.0, http 0.1.0, mvc 0.1.0, core 0.1.0, minify 0.1.2, nyholm/psr7 1.8.3, nyholm/psr7-server 1.1.0, psr/container 2.0.2, psr/http-factory 1.1.0, psr/http-message 2.0, psr/http-server-handler 1.0.2, psr/http-server-middleware 1.0.2.
- Reproduce: open the `Live Composer advisory audit` job of the run above, or run `composer audit --locked` in the repository root and in `homologation/browser`. No advisory applies, so nothing needed policy 6A treatment.

### 2. Real browser, public packages only

The fixture installs exclusively from Packagist (no path or VCS repository; `composer.lock` pins the versions above). A build step generates the Design System foundation CSS and two tenant stylesheets with the public runtime, then compiles (with Minify), hashes and publishes them with Assets. The runtime application then serves them through real GouveaTech HTTP routing and renders the page through GouveaTech MVC, with a per-response nonce, `default-src 'none'; style-src 'self'; script-src 'nonce-…'` and no `unsafe-*`. Real Google Chrome 159 (headless) drove it on PHP 8.1 and PHP 8.5.

| Area | Result (both PHP versions: 597 PASS, 0 FAIL) |
|---|---|
| Published bytes | All six manifest assets, fetched over HTTP, match SHA-256 and SRI, MIME (`text/css`, `text/javascript`), immutable cache and `nosniff`; unknown names and traversal attempts are refused. |
| Widths | 1920, 1440, 1366, 1280, 1024, 768 and 390 px (exact iframe widths) for light, dark, tenant none/alpha/beta/both, and automatic with a light and a dark system scheme: no horizontal scroll anywhere. |
| Computed styles | Page and text colours, base button and each tenant button colour and radius match the values predicted by the Design System runtime (e.g. dark page `rgb(8, 20, 40)`, alpha button `rgb(123, 224, 176)` with 16 px, beta `rgb(214, 179, 255)` with 4 px). |
| Tenant independence | With both tenants on one page, each box gets only its own colour and radius; the base button is unchanged. |
| SRI | Every stylesheet and the module entry carry sha256 integrity and load. |
| ImportMap and module | The bare specifier `lib/greeting` resolved through the generated ImportMap; the module ran (`Hello from Assets module`) at every width. |
| CSP | Zero `securitypolicyviolation` events in every positive run. A nonce-only `script-src` (no `'self'`) was enough for the module and its import. |
| Negative controls | Wrong stylesheet SRI: page stays unstyled. Wrong module SRI: module does not run. ImportMap removed: bare import fails, module does not run. Inline script and inline style attribute without nonce: blocked, reported as `script-src-elem` and `style-src-attr`, and the inline code did not execute. |

Real-browser results cover the fixture pages above. They do not certify any other interface as accessible.

### Observations (not defects)

- PHP's built-in server appends `;charset=UTF-8` to `Content-Type` for assets; a production web server controls this header.
- Fixture routes `/__manifest`, `/__expected` and `/__harness` exist only in the fixture, not in the library.

## Final verdict

**APROVADO, PUBLICADO E HOMOLOGADO.** Both pending proofs passed with real evidence: the live audit is clean and the integrated browser homologation passed on Ubuntu in real Chrome, with negative controls. No defect was found, no distributed code was changed, and `v0.1.0` was not moved.
