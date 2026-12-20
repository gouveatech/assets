# Integration guide

## PHP templates and MVC

Build and publish assets in the deployment/build phase. In an MVC template, inject `AssetManifest`, `AssetUrlResolver`, and `HtmlAssetRenderer` as application services; do not construct a compiler in request handling. Emit the stylesheet and ImportMap before the module script. Generate one secure nonce per response and use it both in the ImportMap tag and the `script-src` CSP directive.

## Deploy without Node.js

Run a PHP build script in CI or during release preparation. Copy the content-addressed output and manifest to the public directory/CDN. Keep every output file from the manifest before switching traffic to that manifest. Since file names include the SHA-256 digest of final bytes, cache immutable files for a year. Serve the manifest with revalidation or a short cache lifetime. Retain old hashed files until no active application version or CDN cache needs them.

## Minification

Install `gouveatech/minify:^0.1.2` only in the build environment and pass `new MinifyAdapter(new Minifier())` to `AssetCompiler`. Mark CSS or JavaScript definitions with `minify: true`. Images and fonts cannot be passed to a minifier. A requested minification without a provider or any provider failure aborts compilation.

## CDN and HTTP

Pass an HTTPS CDN prefix to `AssetUrlResolver`. Configure the CDN to serve the exact published bytes and suitable CORS headers for SRI. The library does not implement HTTP controllers or cache headers; the application can use its HTTP package to deliver the manifest and static files with the policies above.

## Design System

Register the Design System CSS, fonts, and images as application assets. Preserve their upstream license and notices. Use a distinct logical namespace such as `design/tokens.css`; no dependency on `gouveatech/design-system` is required.
