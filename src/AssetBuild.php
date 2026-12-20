<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use InvalidArgumentException;
use JsonException;

/** Immutable build output. Creating a build does not write or publish files. */
final class AssetBuild
{
    /** @var array<string, BuiltAsset> */
    private readonly array $assets;

    /** @param array<array-key, mixed> $assets */
    public function __construct(array $assets)
    {
        $indexed = [];
        foreach ($assets as $asset) {
            if (!$asset instanceof BuiltAsset) {
                throw new InvalidArgumentException('Asset builds contain only compiled assets.');
            }
            if (isset($indexed[$asset->record->name])) {
                throw new InvalidArgumentException('Asset builds cannot contain duplicate logical names.');
            }
            $indexed[$asset->record->name] = $asset;
        }
        ksort($indexed, SORT_STRING);
        $this->assets = $indexed;
    }

    /** @return list<BuiltAsset> */
    public function all(): array
    {
        return array_values($this->assets);
    }

    public function get(string $name): BuiltAsset
    {
        return $this->assets[$name] ?? throw new AssetException('The requested asset is not part of this build.');
    }

    /** Deterministic JSON independent of catalog insertion order or filesystem paths. */
    public function manifestJson(): string
    {
        $assets = [];
        foreach ($this->assets as $name => $asset) {
            $record = $asset->record->toArray();
            sort($record['dependencies'], SORT_STRING);
            $assets[$name] = $record;
        }

        try {
            return json_encode(
                ['format' => 'gouveatech-assets', 'version' => 1, 'assets' => (object) $assets],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ) . "\n";
        } catch (JsonException) {
            throw new AssetException('The asset manifest could not be encoded.');
        }
    }
}
