# Architecture

## Stages

1. **Catalog**: explicit logical names, source-relative paths, types, and declared dependencies.
2. **Compile**: read regular files under one source root, enforce size limits, optionally minify CSS/JavaScript, and calculate SHA-256/SRI over the exact resulting bytes. The build is in memory and has no publication side effects.
3. **Publish**: write content-addressed files without replacing a conflicting file, then atomically replace the JSON manifest. The manifest is validated before writing and verified after publication.
4. **Runtime**: load a manifest, optionally verify published bytes, resolve public URLs, and render escaped HTML tags or ImportMap JSON. Runtime APIs never compile source files.

## Determinism

Catalog order is stable topological order, with logical-name ordering for ready nodes. Manifest entries and dependencies are sorted. Output names depend on the final content hash and extension, not source path or checkout location. A minifier changes the bytes first; the hash always represents the bytes that will be published.

## Boundaries

PHP 8.1+ features only; no Node.js. The runtime package requires PHP only. `gouveatech/minify` is an optional build-time adapter. MVC, HTTP, and Design System integrations are composed by the application and do not become package dependencies.

## Publication and concurrency

Each content-addressed file is created through a same-directory temporary file and an atomic no-clobber hard link. A concurrent build with identical content accepts the existing file only after comparing bytes. The output filesystem must support hard links; unsupported filesystems fail closed. NTFS and common Linux filesystems support this operation. The manifest is atomically renamed last, so readers see either the previous complete generation or the new complete generation. Two concurrent publishers can make either valid generation current; stale hashed files remain available.

Directory-entry checks and opened-file identity checks detect ordinary symlink and replacement attempts. PHP does not expose a portable `openat`/directory-handle API with no-follow guarantees on every supported platform. The source and public directories therefore must remain controlled by the application/release process; hostile users must not have write access to them during build or publication.
