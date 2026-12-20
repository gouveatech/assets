<?php
declare(strict_types=1);

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$rawArguments = $GLOBALS['argv'] ?? [];
if (!is_array($rawArguments)) {
    throw new RuntimeException('A command-line argument list is required.');
}
$arguments = [];
foreach ($rawArguments as $argument) {
    if (!is_string($argument)) {
        throw new RuntimeException('The publisher fixture received a non-string argument.');
    }
    $arguments[] = $argument;
}
if (count($arguments) !== 6) {
    throw new RuntimeException('The publisher fixture received an invalid argument list.');
}
$public = $arguments[1];
$sources = $arguments[2];
$source = $arguments[3];
$gate = $arguments[4];
$ready = $arguments[5];
$catalog = (new AssetCatalog())->add(new AssetDefinition('image', $source, AssetType::Image));
$build = (new AssetCompiler($sources))->compile($catalog);
file_put_contents($ready, 'ready');

$deadline = microtime(true) + 10;
while (!is_file($gate) && microtime(true) < $deadline) {
    usleep(1000);
}
if (!is_file($gate)) {
    exit(2);
}

(new AssetPublisher($public))->publish($build);
