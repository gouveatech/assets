<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/** Safe, escaped HTML tags for public assets; script and stylesheet content stays external. */
final class HtmlAssetRenderer
{
    public function __construct(private readonly AssetUrlResolver $urls)
    {
    }

    public function stylesheet(string $name): string
    {
        $asset = $this->requireType($name, AssetType::Stylesheet);

        return '<link rel="stylesheet" href="' . self::escape($this->urls->url($name))
            . '" integrity="' . self::escape($asset->integrity) . '" crossorigin="anonymous">';
    }

    public function moduleScript(string $name, ?string $nonce = null): string
    {
        $asset = $this->requireType($name, AssetType::JavaScript);
        $nonceAttribute = '';
        if ($nonce !== null) {
            ImportMap::assertValidNonce($nonce);
            $nonceAttribute = ' nonce="' . self::escape($nonce) . '"';
        }

        return '<script type="module" src="' . self::escape($this->urls->url($name))
            . '" integrity="' . self::escape($asset->integrity) . '" crossorigin="anonymous"' . $nonceAttribute . '></script>';
    }

    public function preloadFont(string $name): string
    {
        $asset = $this->requireType($name, AssetType::Font);
        $mime = $asset->type->mimeType($asset->extension);

        return '<link rel="preload" href="' . self::escape($this->urls->url($name))
            . '" as="font" type="' . self::escape($mime) . '" crossorigin="anonymous">';
    }

    public function importMap(string $nonce): string
    {
        return $this->urls->importMap()->scriptTag($nonce);
    }

    private function requireType(string $name, AssetType $expected): AssetRecord
    {
        $asset = $this->urls->record($name);
        if ($asset->type !== $expected) {
            throw new AssetException('The requested asset type does not match this HTML element.');
        }

        return $asset;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
