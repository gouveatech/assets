# Changelog

## Unreleased

- Initial candidate implementation for independent audit.
- Independent audit (GT-FRAMEWORK-014-REAUDIT-001) fixes: `ImportMap` rejects protocol-relative URLs; manifest names reserved on Windows are rejected with any extension chain; configured directories reject NTFS junctions and trailing-separator symlinks; the publisher re-validates its directory before every write, verifies every referenced file before replacing the manifest, and refuses a manifest the loader could not read (`AssetManifest::MAX_FILE_BYTES`); concurrent manifest replacement retries a bounded number of times on Windows sharing violations (reproduced 3 failures in 25 local runs before, 0 in 40 after); runtime documentation now loads the manifest without re-hashing on each request.
- Added deterministic SHA-256 asset compilation, safe manifest publication, runtime URL resolution, native ImportMap output, optional Minify integration, and PHP examples.
