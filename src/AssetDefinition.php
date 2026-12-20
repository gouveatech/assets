<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use InvalidArgumentException;

/** A logical asset name, an application-owned relative source path and its media kind. */
final class AssetDefinition
{
    /** @var list<string> */
    public readonly array $dependencies;
    public readonly string $extension;

    /** @param array<array-key, mixed> $dependencies logical assets that must be declared first */
    public function __construct(
        public readonly string $name,
        public readonly string $source,
        public readonly AssetType $type,
        array $dependencies = [],
        public readonly bool $minify = false,
    ) {
        self::assertName($name);
        self::assertSourcePath($source);

        $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if (!$type->acceptsExtension($extension)) {
            throw new InvalidArgumentException('The asset source extension does not match its declared type.');
        }
        if ($minify && !$type->supportsMinification()) {
            throw new InvalidArgumentException('Only CSS and JavaScript assets can be minified.');
        }

        $checkedDependencies = [];
        foreach ($dependencies as $dependency) {
            if (!is_string($dependency)) {
                throw new InvalidArgumentException('Asset dependencies must be logical asset names.');
            }
            self::assertName($dependency);
            if ($dependency === $name) {
                throw new InvalidArgumentException('An asset cannot depend on itself.');
            }
            if (in_array($dependency, $checkedDependencies, true)) {
                throw new InvalidArgumentException('Duplicate asset dependencies are not allowed.');
            }
            $checkedDependencies[] = $dependency;
        }

        sort($checkedDependencies, SORT_STRING);
        $this->dependencies = $checkedDependencies;
        $this->extension = $extension;
    }

    public static function assertName(string $name): void
    {
        if (strlen($name) > 160
            || preg_match('/\A[A-Za-z_][A-Za-z0-9._-]*(?:\/[A-Za-z0-9_][A-Za-z0-9._-]*)*\z/D', $name) !== 1
        ) {
            throw new InvalidArgumentException('Asset names must be simple, relative identifiers.');
        }
    }

    public static function assertSourcePath(string $path): void
    {
        if ($path === '' || strlen($path) > 1024
            || preg_match('//u', $path) !== 1
            || preg_match('/[\x00-\x1f\x7f\\\\?#%]/u', $path) === 1
            || strpbrk($path, ':*?"<>|') !== false
            || str_starts_with($path, '/')
            || preg_match('/\A[A-Za-z]:/D', $path) === 1
        ) {
            throw new InvalidArgumentException('Asset source paths must be safe relative paths.');
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..'
                || str_ends_with($segment, '.') || str_ends_with($segment, ' ')
                || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?\z/iD', $segment) === 1
            ) {
                throw new InvalidArgumentException('Asset source paths contain an unsupported or traversal segment.');
            }
        }
    }
}
