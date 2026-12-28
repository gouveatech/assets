# GouveaTech Assets

A PHP-first asset build and publication library. It creates reproducible SHA-256 filenames and a validated manifest for CSS, JavaScript modules, images, and fonts. Runtime URL resolution does not read source files or build assets.

## Requirements and installation

- PHP `>=8.1 <8.6`
- Composer 2
- No Node.js runtime or frontend framework

```sh
composer require gouveatech/assets:^0.1
```

Optional integrations are not required by the package. For build-time minification, install `gouveatech/minify:^0.1.2`. MVC templates can use the renderer directly; HTTP delivery and design-system assets remain consumer integrations.

## Build, publish, resolve

Keep source assets in an application-owned directory. Declare every public asset explicitly; logical names are stable identifiers and source paths are relative to one configured root.

```php
use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\AssetUrlResolver;
use GouveaTech\Assets\HtmlAssetRenderer;

$catalog = (new AssetCatalog())
    ->add(new AssetDefinition('site.css', 'css/site.css', AssetType::Stylesheet))
    ->add(new AssetDefinition('app', 'js/app.mjs', AssetType::JavaScript, ['shared/messages']))
    ->add(new AssetDefinition('shared/messages', 'js/messages.mjs', AssetType::JavaScript));

// Run this during a release/build step, never on each HTTP request.
$build = (new AssetCompiler(__DIR__ . '/assets-src'))->compile($catalog);
$manifest = (new AssetPublisher(__DIR__ . '/public/assets'))->publish($build);

// Runtime loads the manifest without constructing a compiler. `false` skips re-hashing every published
// file on each request; the content-hashed URLs and SRI already protect the browser. Verify the files once
// per deployment instead (`AssetManifest::load($path)` or `$manifest->verifyIntegrity($dir)` in a release or health check).
$manifest = \GouveaTech\Assets\AssetManifest::load(__DIR__ . '/public/assets/asset-manifest.json', false);
$renderer = new HtmlAssetRenderer(new AssetUrlResolver($manifest, '/assets'));
echo $renderer->stylesheet('site.css');
echo $renderer->importMap($requestNonce);
echo $renderer->moduleScript('app');
```

The JavaScript files use native ES modules. `AssetUrlResolver::importMap()` maps each declared JavaScript logical name to its content-addressed URL. The manifest dependency graph is validated and serialized deterministically; it does not rewrite JavaScript imports.

## Browser security and caching

Stylesheets and module entry scripts are emitted as external resources with Subresource Integrity. The renderer does not attach integrity metadata to each transitive JavaScript import. The ImportMap is JSON in an inline `<script type="importmap">` element, as required by current browser HTML semantics. Supply a fresh, unpredictable response nonce to `HtmlAssetRenderer::importMap()` and put the same nonce in the response `Content-Security-Policy` header. If the policy uses a nonce based `script-src`, pass that nonce to `moduleScript()` too. Do not add `unsafe-inline` to make the map work. If policy uses hashes instead, calculate and maintain the hash for the exact serialized JSON emitted by the application; external scripts also need a matching CSP source policy.

Serve hashed files with `X-Content-Type-Options: nosniff` and the media type from `AssetType::mimeType()`. Serve SVG files from a cookie-less origin or add `Content-Security-Policy: sandbox` to their responses, because a directly opened SVG can run script. Serve hashed files with `Cache-Control: public, max-age=31536000, immutable`. Revalidate the manifest or deliver it with a short/no-cache policy. New builds write immutable files first and atomically replace the manifest last. Published files take the permissions of the publishing process (its `umask`); make sure the web server's account can read them. Old hashed files are intentionally retained; garbage collection should be a separate deployment task that respects active releases and CDN caches.

To use a CDN, pass an HTTPS prefix with no credentials, query, or fragment:

```php
$urls = new AssetUrlResolver($manifest, '/assets', 'https://cdn.example.test/assets');
```

Ensure the CDN publishes the same hashed bytes and allows the required CORS behavior for SRI-protected cross-origin resources.

## Examples

```sh
php vendor/gouveatech/assets/examples/build.php
composer require gouveatech/minify:^0.1.2
php vendor/gouveatech/assets/examples/build-minified.php
```

The first example is self-contained. The second requires the optional Minify package. Both build from the files shipped with this package and use a temporary output directory unless otherwise documented in the script.

See [API](docs/API.md), [integration](docs/INTEGRATION.md), [architecture](ARCHITECTURE.md), and [threat model](THREAT-MODEL.md).

## License

Version 0.2.0 is source-available under the MIT License, Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, study, modification, redistribution and integration into commercial software and paid SaaS products with substantial independent functionality, including where the package contributes substantially to product value. Selling or hosting the Software itself, or a substantially equivalent renamed or mechanically modified package, remains restricted. Preserve original notices and identify authorship accurately. The published v0.1.0 release remains under its original terms. This is not an OSI-approved Open Source license. See [LICENSE](LICENSE).
