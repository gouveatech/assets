# API overview

- `AssetDefinition`: validated logical name, relative source, `AssetType`, dependencies, and optional minification flag.
- `AssetCatalog`: explicit registration, case-insensitive duplicate detection, dependency validation, and deterministic ordering.
- `AssetCompiler`: bounded, read-only compilation from one source root; accepts an optional `MinifierInterface`.
- `AssetBuild` / `BuiltAsset`: immutable-in-practice in-memory output. The content hash and size are checked against each record.
- `AssetPublisher`: explicit persistence of hashed files and an atomic manifest.
- `AssetManifest`: schema validation and optional on-disk integrity verification.
- `AssetUrlResolver`: base path or HTTPS CDN URL resolution and ImportMap creation.
- `ImportMap`: deterministic JSON and nonce-required HTML rendering.
- `HtmlAssetRenderer`: escaped stylesheet, module, font preload, and ImportMap tags.
- `Integration\MinifyAdapter`: optional adapter for `gouveatech/minify` v0.1.2.

All public failures use `AssetException` or constructor `InvalidArgumentException` with messages that do not include local paths or provider exception details. Full method signatures and versioned contracts are in the PHP types under `src/`.

Source paths permit valid UTF-8 names within the configured root but reject Windows drive/stream syntax, reserved device names, trailing dots/spaces, encoded path delimiters, and traversal. Logical asset names are deliberately ASCII identifiers. `HtmlAssetRenderer::moduleScript($name, $nonce)` accepts an optional standard Base64 CSP nonce for external modules when the consumer's `script-src` policy requires one; ImportMap rendering always requires a nonce.
