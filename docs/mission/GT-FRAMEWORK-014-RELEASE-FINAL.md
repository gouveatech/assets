# GT-FRAMEWORK-014-RELEASE-FINAL - Assets v0.1.0

## Retomada

- Assets v0.1.0 is indexed and installed from Packagist ZIP dist; source/dist match 60612f4fc1724417aa537f0e49581ed4b50948da.
- Design System v0.1.0 is indexed and installed publicly; source/dist match 45a6d4da64e77125ddcca7bd4794ea10091c497f.
- The 59-test suite, distributed examples, and synthetic HTTP + MVC integration passed against public installed runtimes.
- Final verdict remains blocked by the unreachable Composer advisory endpoint and Windows headless-browser IPC denial; these checks found no package defect.

## Release

**GitHub release published; public dist and synthetic runtime integration verified; final homologation incomplete.** Do not assert APROVADO, PUBLICADO E HOMOLOGADO while the live Composer audit and integrated browser check remain unverified.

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

## Quality, audit, and verdict

- composer validate --strict: passed in public consumer.
- composer audit --locked: blocked by unreachable remote advisory endpoint; offline fallback cannot establish current status.
- Assets suite and distributed examples: passed as stated above.
- Public loopback integration passed for manifest, hash/SRI, ImportMap, minification, publication completion, cache busting, MVC render, HTTP delivery, CSP, and tenant asset isolation.
- Code Audit on changed content: zero findings. Prior git metadata audit had zero findings; final report commit will be checked before push.
- No Assets product defect was identified. Remaining blocks are verification limits of this runner, not a known defect deferred under policy 6A.

## Credential handling

The earlier exposed credential was a GitHub OAuth token. This mission did not print or query its value and did not verify or assume that it was rotated.

## Final verdict

**BLOCKED - partial public homologation completed.** Assets v0.1.0 is published and installed from the correct Packagist dist; package tests, examples, and non-browser integration passed. Do not record final approval until a live locked Composer audit and integrated browser check at the seven required widths can run in a suitable environment.
