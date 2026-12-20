# Threat model

## Protected properties

- Build reads only registered regular files below the configured source root.
- Public URLs use validated logical names and content-addressed filenames.
- Manifest JSON, HTML attributes, and ImportMap values are validated and escaped.
- Publication does not overwrite conflicting hashed content and replaces the manifest only after all assets are written.
- Optional minifier errors fail the complete compile operation without exposing provider exceptions.

## Attacker capabilities considered

- Supplying malicious asset names, paths, manifest values, URL prefixes, or CSP nonces.
- Creating ordinary symlinks or Windows junctions, or replacing files or the configured directory itself, when those paths are writable.
- Causing concurrent builds or interrupted writes.
- Supplying large or malformed files.

## Assumptions and limits

The caller controls catalog definitions and the build/publication directories. A process with write access to those directories can still change files after this library returns. PHP cannot provide portable directory-descriptor-relative no-follow operations on every supported platform, so hostile concurrent writers to those directories are outside the protection boundary. The publisher narrows that window by re-validating its directory identity before each write, but a race inside a single filesystem call cannot be closed in portable PHP. Directory entries are not `fsync`ed (PHP has no portable API), so after a power loss during publication the previous manifest can reappear; it never points at a missing or partial file because files are `fsync`ed first and the manifest is replaced last. Deployments should use a release account and filesystem permissions that exclude untrusted writers.

The library does not sanitize SVG, validate JavaScript semantics, prevent malicious CSS, set HTTP headers, or manage CDN invalidation. The renderer attaches SRI to direct stylesheet and module script elements; the library does not attach integrity metadata to every transitive JavaScript module import. Those remain application/deployment responsibilities. CSP nonces must be generated per response by a cryptographically secure source and echoed into the HTTP header by the consumer.
