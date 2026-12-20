<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . '_bootstrap.php';

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\AssetUrlResolver;
use GouveaTech\Assets\HtmlAssetRenderer;

$source = __DIR__ . DIRECTORY_SEPARATOR . 'source';
$providedOutput = $argv[1] ?? null;
$output = $providedOutput ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-assets-example-' . bin2hex(random_bytes(8));
if (!is_dir($output) && !mkdir($output, 0775, true) && !is_dir($output)) {
    throw new RuntimeException('The example output directory could not be created.');
}

$catalog = (new AssetCatalog())
    ->add(new AssetDefinition('demo/site.css', 'site.css', AssetType::Stylesheet))
    ->add(new AssetDefinition('demo/app', 'app.mjs', AssetType::JavaScript, ['demo/messages']))
    ->add(new AssetDefinition('demo/messages', 'messages.mjs', AssetType::JavaScript))
    ->add(new AssetDefinition('demo/logo', 'logo.svg', AssetType::Image));
$build = (new AssetCompiler($source))->compile($catalog);
$manifest = (new AssetPublisher($output))->publish($build);
$urls = new AssetUrlResolver($manifest, '/assets');
$html = new HtmlAssetRenderer($urls);
$nonce = base64_encode(random_bytes(24));

echo "Content-hashed files published to: {$output}" . PHP_EOL;
echo 'Cache policy for these immutable files: public, max-age=31536000, immutable' . PHP_EOL;
echo $html->stylesheet('demo/site.css') . PHP_EOL;
echo $html->importMap($nonce) . PHP_EOL;
echo $html->moduleScript('demo/app', $nonce) . PHP_EOL;
echo 'Use the same nonce in the response Content-Security-Policy header.' . PHP_EOL;

if ($providedOutput === null) {
    foreach (new DirectoryIterator($output) as $file) {
        if (!$file->isDot() && ($file->isFile() || $file->isLink())) {
            unlink($file->getPathname());
        }
    }
    rmdir($output);
}
