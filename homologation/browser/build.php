<?php
declare(strict_types=1);

// Build step: runs once, never during a request. Generates Design System and tenant CSS with the public
// design-system runtime, then compiles, minifies and publishes everything with the public assets runtime.
require __DIR__ . '/vendor/autoload.php';

use Fixture\Tenants;
use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\Integration\MinifyAdapter;
use GouveaTech\DesignSystem\CssRenderer;
use GouveaTech\Minify\Minifier;

$source = __DIR__ . '/build/source';
$public = __DIR__ . '/build/public';
foreach ([$source, $public] as $directory) {
    if (!is_dir($directory) && !mkdir($directory, 0775, true)) {
        throw new RuntimeException('Cannot create a build directory.');
    }
}
foreach (glob($public . '/*') ?: [] as $stale) {
    unlink($stale);
}

file_put_contents($source . '/design-system.css', CssRenderer::foundation()->css);
$catalog = (new AssetCatalog())
    ->add(new AssetDefinition('design/system.css', 'design-system.css', AssetType::Stylesheet, [], true))
    ->add(new AssetDefinition('site.css', 'site.css', AssetType::Stylesheet, ['design/system.css'], true))
    ->add(new AssetDefinition('lib/greeting', 'greeting.mjs', AssetType::JavaScript, [], true))
    ->add(new AssetDefinition('app', 'app.mjs', AssetType::JavaScript, ['lib/greeting'], true));
copy(__DIR__ . '/assets-src/site.css', $source . '/site.css');
copy(__DIR__ . '/assets-src/app.mjs', $source . '/app.mjs');
copy(__DIR__ . '/assets-src/lib/greeting.mjs', $source . '/greeting.mjs');
foreach (Tenants::all() as $id => $tenant) {
    file_put_contents($source . '/tenant-' . $id . '.css', CssRenderer::tenant($tenant)->css);
    $catalog->add(new AssetDefinition('tenant/' . $id . '.css', 'tenant-' . $id . '.css', AssetType::Stylesheet, ['design/system.css'], true));
}

$build = (new AssetCompiler($source, new MinifyAdapter(new Minifier())))->compile($catalog);
$manifest = (new AssetPublisher($public))->publish($build);
foreach ($manifest->all() as $record) {
    echo $record->name, ' ', $record->path, ' ', $record->size, ' bytes', PHP_EOL;
}
