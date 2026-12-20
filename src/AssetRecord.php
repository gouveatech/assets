<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/** Public, path-free metadata for one published asset. */
final class AssetRecord
{
    /** @param list<string> $dependencies */
    public function __construct(
        public readonly string $name,
        public readonly AssetType $type,
        public readonly string $path,
        public readonly string $sha256,
        public readonly string $integrity,
        public readonly int $size,
        public readonly array $dependencies,
        public readonly string $extension,
    ) {
    }

    /** @return array{type:string,path:string,sha256:string,integrity:string,size:int,dependencies:list<string>} */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'path' => $this->path,
            'sha256' => $this->sha256,
            'integrity' => $this->integrity,
            'size' => $this->size,
            'dependencies' => $this->dependencies,
        ];
    }
}
