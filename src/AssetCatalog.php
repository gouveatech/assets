<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use InvalidArgumentException;

/** An explicit, deterministic collection of asset definitions. */
final class AssetCatalog
{
    /** @var array<string, AssetDefinition> */
    private array $assets = [];

    /** @var array<string, string> */
    private array $foldedNames = [];

    public function add(AssetDefinition $asset): self
    {
        $folded = strtolower($asset->name);
        if (isset($this->assets[$asset->name]) || isset($this->foldedNames[$folded])) {
            throw new InvalidArgumentException('Asset names must be unique, including on case-insensitive filesystems.');
        }

        $this->assets[$asset->name] = $asset;
        $this->foldedNames[$folded] = $asset->name;

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->assets[$name]);
    }

    public function get(string $name): AssetDefinition
    {
        return $this->assets[$name] ?? throw new AssetException('The requested asset is not registered.');
    }

    /** @return list<AssetDefinition> A stable topological order; ties are sorted by logical name. */
    public function ordered(): array
    {
        $remaining = [];
        $dependents = [];
        foreach ($this->assets as $name => $asset) {
            $remaining[$name] = count($asset->dependencies);
            foreach ($asset->dependencies as $dependency) {
                if (!isset($this->assets[$dependency])) {
                    throw new AssetException('An asset dependency is not registered.');
                }
                $dependents[$dependency][] = $name;
            }
        }

        $ready = [];
        foreach ($remaining as $name => $count) {
            if ($count === 0) {
                $ready[] = $name;
            }
        }
        sort($ready, SORT_STRING);

        $ordered = [];
        while ($ready !== []) {
            $name = array_shift($ready);
            $ordered[] = $this->assets[$name];
            foreach ($dependents[$name] ?? [] as $dependent) {
                --$remaining[$dependent];
                if ($remaining[$dependent] === 0) {
                    $ready[] = $dependent;
                }
            }
            sort($ready, SORT_STRING);
        }

        if (count($ordered) !== count($this->assets)) {
            throw new AssetException('Asset dependencies contain a cycle.');
        }

        return $ordered;
    }

    /** @return list<AssetDefinition> */
    public function all(): array
    {
        $assets = array_values($this->assets);
        usort($assets, static fn (AssetDefinition $left, AssetDefinition $right): int => strcmp($left->name, $right->name));

        return $assets;
    }
}
