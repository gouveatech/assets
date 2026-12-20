<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . '_bootstrap.php';

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\Integration\MinifyAdapter;
use GouveaTech\Minify\Minifier;

$output = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-assets-minified-' . bin2hex(random_bytes(8));
if (!mkdir($output, 0775, true)) {
    throw new RuntimeException('The example output directory could not be created.');
}
$catalog = (new AssetCatalog())
    ->add(new AssetDefinition('demo/site.css', 'site.css', AssetType::Stylesheet, [], true))
    ->add(new AssetDefinition('demo/app', 'app.mjs', AssetType::JavaScript, [], true));
$build = (new AssetCompiler(
    __DIR__ . DIRECTORY_SEPARATOR . 'source',
    new MinifyAdapter(new Minifier()),
))->compile($catalog);
$manifest = (new AssetPublisher($output))->publish($build);

foreach ($manifest->all() as $record) {
    echo $record->name . ' ' . $record->sha256 . ' ' . $record->size . ' bytes' . PHP_EOL;
}
foreach (new DirectoryIterator($output) as $file) {
    if (!$file->isDot() && ($file->isFile() || $file->isLink())) {
        unlink($file->getPathname());
    }
}
rmdir($output);
