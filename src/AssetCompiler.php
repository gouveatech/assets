<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use Throwable;

/** Reads and compiles registered sources without writing to the publication directory. */
final class AssetCompiler
{
    private readonly string $sourceRoot;

    public function __construct(
        string $sourceRoot,
        private readonly ?MinifierInterface $minifier = null,
        private readonly int $maxAssetBytes = 16_777_216,
        private readonly int $maxTotalBytes = 67_108_864,
    ) {
        $realRoot = realpath($sourceRoot);
        if ($realRoot === false || !is_dir($realRoot) || !DirectoryGuard::isPlainDirectory($sourceRoot)) {
            throw new AssetException('The configured asset source root is unavailable.');
        }
        if ($maxAssetBytes < 1 || $maxTotalBytes < $maxAssetBytes) {
            throw new AssetException('Asset build limits are invalid.');
        }
        $normalizedRoot = rtrim($realRoot, DIRECTORY_SEPARATOR);
        $this->sourceRoot = $normalizedRoot === '' ? DIRECTORY_SEPARATOR : $normalizedRoot;
    }

    public function compile(AssetCatalog $catalog): AssetBuild
    {
        $built = [];
        $totalBytes = 0;
        foreach ($catalog->ordered() as $definition) {
            $content = $this->readSource($definition->source);
            if ($definition->minify) {
                if ($this->minifier === null) {
                    throw new AssetException('Minification was requested without a configured minifier.');
                }
                try {
                    $content = $this->minifier->minify($definition->type, $content);
                } catch (Throwable) {
                    throw new AssetException('The asset could not be minified.');
                }
            }

            $size = strlen($content);
            if ($size > $this->maxAssetBytes || $totalBytes > $this->maxTotalBytes - $size) {
                throw new AssetException('The compiled assets exceed the configured size limit.');
            }
            $totalBytes += $size;
            $sha256 = hash('sha256', $content);
            $integrity = 'sha256-' . base64_encode((string) hex2bin($sha256));
            $record = new AssetRecord(
                $definition->name,
                $definition->type,
                $sha256 . '.' . $definition->extension,
                $sha256,
                $integrity,
                $size,
                $definition->dependencies,
                $definition->extension,
            );
            $built[] = new BuiltAsset($record, $content);
        }

        return new AssetBuild($built);
    }

    private function readSource(string $relativePath): string
    {
        $resolved = $this->resolveSourcePath($relativePath);
        $candidate = $this->sourceRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $handle = @fopen($resolved, 'rb');
        if (!is_resource($handle)) {
            throw new AssetException('An asset source file could not be read.');
        }
        try {
            $opened = fstat($handle);
            clearstatcache(true, $candidate);
            $current = @lstat($candidate);
            $resolvedAfterOpen = $this->resolveSourcePath($relativePath);
            if (!is_array($opened) || !is_array($current) || is_link($candidate)
                || !$this->samePath($resolved, $resolvedAfterOpen)
                || !$this->sameFile($opened, $current)
            ) {
                throw new AssetException('An asset source changed while it was being opened.');
            }

            $content = stream_get_contents($handle, $this->maxAssetBytes + 1);
            if (!is_string($content)) {
                throw new AssetException('An asset source file could not be read.');
            }
            if (strlen($content) > $this->maxAssetBytes) {
                throw new AssetException('An asset source exceeds the configured size limit.');
            }

            $after = fstat($handle);
            clearstatcache(true, $candidate);
            $pathAfter = @lstat($candidate);
            $resolvedAfterRead = $this->resolveSourcePath($relativePath);
            if (!is_array($after) || !is_array($pathAfter) || is_link($candidate)
                || !$this->samePath($resolved, $resolvedAfterRead)
                || !$this->sameFile($opened, $after)
                || !$this->sameFile($opened, $pathAfter)
            ) {
                throw new AssetException('An asset source changed while it was being read.');
            }

            return $content;
        } finally {
            fclose($handle);
        }
    }

    private function resolveSourcePath(string $relativePath): string
    {
        clearstatcache(true, $this->sourceRoot);
        if (!DirectoryGuard::isPlainDirectory($this->sourceRoot) || realpath($this->sourceRoot) === false) {
            throw new AssetException('The configured asset source root changed during compilation.');
        }

        $segments = explode('/', $relativePath);
        $candidate = $this->sourceRoot;
        foreach ($segments as $index => $segment) {
            $candidate .= DIRECTORY_SEPARATOR . $segment;
            clearstatcache(true, $candidate);
            if (is_link($candidate)) {
                throw new AssetException('Symbolic links are not allowed in asset source paths.');
            }
            $stat = @lstat($candidate);
            if (!is_array($stat)) {
                throw new AssetException('An asset source file is unavailable.');
            }
            $isLast = $index === array_key_last($segments);
            $mode = $stat['mode'] & 0170000;
            if ($isLast && $mode !== 0100000) {
                throw new AssetException('An asset source must be a regular file.');
            }
            if (!$isLast && $mode !== 0040000) {
                throw new AssetException('An asset source directory is unavailable.');
            }
        }

        $resolved = realpath($candidate);
        if ($resolved === false || !$this->isInsideRoot($resolved)) {
            throw new AssetException('An asset source resolves outside its configured root.');
        }

        return $resolved;
    }

    /**
     * @param array<array-key, mixed> $left
     * @param array<array-key, mixed> $right
     */
    private function sameFile(array $left, array $right): bool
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

    private function isInsideRoot(string $path): bool
    {
        $root = $this->sourceRoot === DIRECTORY_SEPARATOR
            ? DIRECTORY_SEPARATOR
            : $this->sourceRoot . DIRECTORY_SEPARATOR;
        if (DIRECTORY_SEPARATOR === '\\') {
            return strncasecmp($path, $root, strlen($root)) === 0;
        }

        return str_starts_with($path, $root);
    }

    private function samePath(string $left, string $right): bool
    {
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($left, $right) === 0 : $left === $right;
    }
}
