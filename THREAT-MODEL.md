# Threat model

## Protected properties

- Build reads only registered regular files below the configured source root.
- Public URLs use validated logical names and content-addressed filenames.
- Manifest JSON, HTML attributes, and ImportMap values are validated and escaped.
- Publication does not overwrite conflicting hashed content and replaces the manifest only after all assets are written.
- Optional minifier errors fail the complete compile operation without exposing provider exceptions.

## Attacker capabilities considered

- Supplying malicious asset names, paths, manifest values, URL prefixes, or CSP nonces.
- Creating ordinary symlinks or replacing files when those paths are writable.
- Causing concurrent builds or interrupted writes.
- Supplying large or malformed files.

## Assumptions and limits

The caller controls catalog definitions and the build/publication directories. A process with write access to those directories can still change files after this library returns. PHP cannot provide portable directory-descriptor-relative no-follow operations on every supported platform, so hostile concurrent writers to those directories are outside the protection boundary. Deployments should use a release account and filesystem permissions that exclude untrusted writers.

The library does not sanitize SVG, validate JavaScript semantics, prevent malicious CSS, set HTTP headers, or manage CDN invalidation. The renderer attaches SRI to direct stylesheet and module script elements; the library does not attach integrity metadata to every transitive JavaScript module import. Those remain application/deployment responsibilities. CSP nonces must be generated per response by a cryptographically secure source and echoed into the HTTP header by the consumer.
