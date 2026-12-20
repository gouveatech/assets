# Security policy

Report vulnerabilities privately through GitHub Security Advisories for `gouveatech/assets`. Do not include private keys, customer data, or production credentials in a report.

The library accepts only explicitly declared asset names and relative source paths. Windows alternate data stream syntax, reserved device names, path traversal, symlinks, and URL delimiters are rejected. Build roots and publication directories must be application-owned and writable only by the release process. Publication requires same-directory hard-link support for atomic no-clobber asset files. Do not let untrusted users modify source assets, the manifest, the output directory, or the web server mapping while a build or request is running.

The pipeline preserves SVG bytes and does not sanitize SVG content. Treat SVG as active browser content: publish only trusted, reviewed SVG files, or sanitize them in a separate controlled step before adding them to the catalog. The package does not inspect JavaScript for unsafe behavior.

Use strict Content Security Policy directives. ImportMaps require an inline JSON script element; render it with a per-response nonce and send the matching nonce in the CSP header. Never enable `unsafe-inline` solely for ImportMaps.
