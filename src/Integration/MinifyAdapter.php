<?php
declare(strict_types=1);

namespace GouveaTech\Assets\Integration;

use GouveaTech\Assets\AssetException;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\MinifierInterface;
use GouveaTech\Minify\Minifier;

/** Optional adapter for gouveatech/minify 0.1.x. */
final class MinifyAdapter implements MinifierInterface
{
    public function __construct(private readonly Minifier $minifier)
    {
    }

    public function minify(AssetType $type, string $content): string
    {
        return match ($type) {
            AssetType::Stylesheet => $this->minifier->css($content),
            AssetType::JavaScript => $this->minifier->js($content),
            default => throw new AssetException('The configured minifier does not support this asset type.'),
        };
    }
}
