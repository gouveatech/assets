<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use JsonException;
use stdClass;

/** Validated runtime metadata loaded separately from the build and publication steps. */
final class AssetManifest
{
    /** Largest manifest file that `load()` accepts; `AssetPublisher` refuses to publish a larger one. */
    public const MAX_FILE_BYTES = 4_194_304;

    /** @param array<string, AssetRecord> $assets */
    private function __construct(private readonly array $assets)
    {
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AssetException('The asset manifest is not valid JSON.');
        }
        if (!$data instanceof stdClass
            || ($data->format ?? null) !== 'gouveatech-assets'
            || ($data->version ?? null) !== 1
            || !(($data->assets ?? null) instanceof stdClass)
        ) {
            throw new AssetException('The asset manifest format is unsupported.');
        }

        $assets = [];
        $folded = [];
        foreach (get_object_vars($data->assets) as $name => $item) {
            $name = (string) $name;
            try {
                AssetDefinition::assertName($name);
            } catch (\InvalidArgumentException) {
                throw new AssetException('The asset manifest contains an invalid asset name.');
            }
            $foldedName = strtolower($name);
            if (isset($folded[$foldedName]) || !$item instanceof stdClass) {
                throw new AssetException('The asset manifest contains duplicate or invalid asset entries.');
            }
            $folded[$foldedName] = true;

            $type = is_string($item->type ?? null) ? AssetType::tryFrom($item->type) : null;
            $path = $item->path ?? null;
            $sha256 = $item->sha256 ?? null;
            $integrity = $item->integrity ?? null;
            $size = $item->size ?? null;
            $dependencies = $item->dependencies ?? null;
            if ($type === null || !is_string($path) || !is_string($sha256) || !is_string($integrity)
                || !is_int($size) || $size < 0 || !is_array($dependencies) || !array_is_list($dependencies)
                || preg_match('/\A[a-f0-9]{64}\z/D', $sha256) !== 1
            ) {
                throw new AssetException('The asset manifest contains invalid metadata.');
            }

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!$type->acceptsExtension($extension)
                || $path !== $sha256 . '.' . $extension
                || preg_match('/\A[a-f0-9]{64}\.[a-z0-9]{2,5}\z/D', $path) !== 1
                || $integrity !== 'sha256-' . base64_encode((string) hex2bin($sha256))
            ) {
                throw new AssetException('The asset manifest contains invalid integrity metadata.');
            }

            $checkedDependencies = [];
            foreach ($dependencies as $dependency) {
                if (!is_string($dependency)) {
                    throw new AssetException('The asset manifest contains invalid dependencies.');
                }
                try {
                    AssetDefinition::assertName($dependency);
                } catch (\InvalidArgumentException) {
                    throw new AssetException('The asset manifest contains invalid dependencies.');
                }
                $checkedDependencies[] = $dependency;
            }
            if (count(array_unique($checkedDependencies)) !== count($checkedDependencies)) {
                throw new AssetException('The asset manifest contains duplicate dependencies.');
            }
            $assets[$name] = new AssetRecord(
                $name,
                $type,
                $path,
                $sha256,
                $integrity,
                $size,
                $checkedDependencies,
                $extension,
            );
        }

        $remaining = [];
        $dependents = [];
        foreach ($assets as $name => $asset) {
            $remaining[$name] = count($asset->dependencies);
            foreach ($asset->dependencies as $dependency) {
                if (!isset($assets[$dependency])) {
                    throw new AssetException('The asset manifest references a missing dependency.');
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
        while ($ready !== []) {
            $name = array_pop($ready);
            foreach ($dependents[$name] ?? [] as $dependent) {
                --$remaining[$dependent];
                if ($remaining[$dependent] === 0) {
                    $ready[] = $dependent;
                }
            }
        }
        if (count(array_filter($remaining, static fn (int $count): bool => $count !== 0)) > 0) {
            throw new AssetException('The asset manifest contains a dependency cycle.');
        }
        ksort($assets, SORT_STRING);

        return new self($assets);
    }

    public static function load(string $manifestPath, bool $verifyFiles = true): self
    {
        clearstatcache(true, $manifestPath);
        if (is_link($manifestPath) || !is_file($manifestPath)) {
            throw new AssetException('The asset manifest file is unavailable.');
        }
        $root = realpath(dirname($manifestPath));
        $resolved = realpath($manifestPath);
        if ($root === false || $resolved === false || !self::samePath(dirname($resolved), $root)) {
            throw new AssetException('The asset manifest path is invalid.');
        }
        $json = self::readRegularFile($resolved, self::MAX_FILE_BYTES, 'The asset manifest');
        $manifest = self::fromJson($json);
        if ($verifyFiles) {
            $manifest->verifyIntegrity($root);
        }

        return $manifest;
    }

    public function get(string $name): AssetRecord
    {
        return $this->assets[$name] ?? throw new AssetException('The requested asset is not in the manifest.');
    }

    /** @return list<AssetRecord> */
    public function all(): array
    {
        return array_values($this->assets);
    }

    public function verifyIntegrity(string $publicDirectory): void
    {
        if (!DirectoryGuard::isPlainDirectory($publicDirectory)) {
            throw new AssetException('The published asset directory must be an existing real directory, not a link or junction.');
        }
        $root = realpath($publicDirectory);
        if ($root === false || !is_dir($root)) {
            throw new AssetException('The published asset directory is unavailable.');
        }

        foreach ($this->assets as $asset) {
            $path = $root . DIRECTORY_SEPARATOR . $asset->path;
            clearstatcache(true, $path);
            if (is_link($path) || !is_file($path)) {
                throw new AssetException('A published asset is unavailable or unsafe.');
            }
            $resolved = realpath($path);
            if ($resolved === false || !self::samePath(dirname($resolved), $root)
                || self::hashRegularFile($path, $asset->size) !== $asset->sha256
            ) {
                throw new AssetException('A published asset failed its integrity check.');
            }
        }
    }

    private static function readRegularFile(string $path, int $limit, string $label): string
    {
        clearstatcache(true, $path);
        $before = @lstat($path);
        if (!is_array($before) || is_link($path) || ($before['mode'] & 0170000) !== 0100000
            || $before['size'] > $limit
        ) {
            throw new AssetException($label . ' file is unavailable or exceeds the configured size limit.');
        }
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            throw new AssetException($label . ' file could not be read.');
        }
        try {
            $opened = fstat($handle);
            clearstatcache(true, $path);
            $current = @lstat($path);
            if (!is_array($opened) || !is_array($current) || is_link($path)
                || !self::sameFile($before, $opened) || !self::sameFile($opened, $current)
            ) {
                throw new AssetException($label . ' file changed while it was being opened.');
            }
            $content = stream_get_contents($handle, $limit + 1);
            if (!is_string($content) || strlen($content) > $limit) {
                throw new AssetException($label . ' file exceeds the configured size limit.');
            }
            $after = fstat($handle);
            clearstatcache(true, $path);
            $pathAfter = @lstat($path);
            if (!is_array($after) || !is_array($pathAfter) || is_link($path)
                || !self::sameFile($opened, $after) || !self::sameFile($opened, $pathAfter)
            ) {
                throw new AssetException($label . ' file changed while it was being read.');
            }

            return $content;
        } finally {
            fclose($handle);
        }
    }

    private static function hashRegularFile(string $path, int $expectedSize): string
    {
        clearstatcache(true, $path);
        $before = @lstat($path);
        if (!is_array($before) || is_link($path) || ($before['mode'] & 0170000) !== 0100000
            || $before['size'] !== $expectedSize
        ) {
            throw new AssetException('A published asset is unavailable or has an invalid size.');
        }
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            throw new AssetException('A published asset could not be read.');
        }
        try {
            $opened = fstat($handle);
            clearstatcache(true, $path);
            $current = @lstat($path);
            if (!is_array($opened) || !is_array($current) || is_link($path)
                || !self::sameFile($before, $opened) || !self::sameFile($opened, $current)
            ) {
                throw new AssetException('A published asset changed while it was being opened.');
            }
            $context = hash_init('sha256');
            $read = 0;
            while (!feof($handle)) {
                $chunk = fread($handle, 1_048_576);
                if (!is_string($chunk) || ($chunk === '' && !feof($handle))) {
                    throw new AssetException('A published asset could not be read completely.');
                }
                $read += strlen($chunk);
                if ($read > $expectedSize) {
                    throw new AssetException('A published asset exceeds its manifest size.');
                }
                hash_update($context, $chunk);
            }
            $after = fstat($handle);
            clearstatcache(true, $path);
            $pathAfter = @lstat($path);
            if ($read !== $expectedSize || !is_array($after) || !is_array($pathAfter) || is_link($path)
                || !self::sameFile($opened, $after) || !self::sameFile($opened, $pathAfter)
            ) {
                throw new AssetException('A published asset changed while it was being verified.');
            }

            return hash_final($context);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<array-key, mixed> $left
     * @param array<array-key, mixed> $right
     */
    private static function sameFile(array $left, array $right): bool
    {
        $leftMode = $left['mode'] ?? null;
        $rightMode = $right['mode'] ?? null;
        if (!is_int($leftMode) || !is_int($rightMode)
            || ($leftMode & 0170000) !== 0100000 || ($rightMode & 0170000) !== 0100000
        ) {
            return false;
        }
        foreach (['dev', 'ino', 'size', 'mtime', 'ctime'] as $field) {
            $leftValue = $left[$field] ?? null;
            $rightValue = $right[$field] ?? null;
            if (is_int($leftValue) && is_int($rightValue) && $leftValue !== 0 && $rightValue !== 0
                && $leftValue !== $rightValue
            ) {
                return false;
            }
        }

        return true;
    }

    private static function samePath(string $left, string $right): bool
    {
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($left, $right) === 0 : $left === $right;
    }
}
