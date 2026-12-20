<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/** Optional build-time minification contract. */
interface MinifierInterface
{
    public function minify(AssetType $type, string $content): string;
}
