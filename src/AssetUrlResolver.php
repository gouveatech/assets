<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/** Resolves validated logical names to content-addressed public URLs. */
final class AssetUrlResolver
{
    private readonly string $prefix;

    public function __construct(
        private readonly AssetManifest $manifest,
        string $basePath = '/assets',
        ?string $cdnPrefix = null,
    ) {
        $path = self::validatePathPrefix($basePath, true);
        if ($cdnPrefix === null) {
            $this->prefix = $path;
            return;
        }

        $parts = parse_url($cdnPrefix);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            throw new AssetException('The CDN prefix must be a safe HTTPS URL without credentials or query data.');
        }
        $host = strtolower((string) $parts['host']);
        if (preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*\z/D', $host) !== 1) {
            throw new AssetException('The CDN hostname is invalid.');
        }
        $port = $parts['port'] ?? null;
        if ($port !== null && $port < 1) {
            throw new AssetException('The CDN port is invalid.');
        }
        $cdnPath = self::validatePathPrefix((string) ($parts['path'] ?? ''), true);
        $this->prefix = 'https://' . $host . ($port === null ? '' : ':' . $port) . $cdnPath;
    }

    public function url(string $name): string
    {
        return rtrim($this->prefix, '/') . '/' . $this->manifest->get($name)->path;
    }

    public function record(string $name): AssetRecord
    {
        return $this->manifest->get($name);
    }

    public function importMap(): ImportMap
    {
        $imports = [];
        foreach ($this->manifest->all() as $asset) {
            if ($asset->type === AssetType::JavaScript) {
                $imports[$asset->name] = $this->url($asset->name);
            }
        }

        return new ImportMap($imports);
    }

    private static function validatePathPrefix(string $path, bool $allowEmpty): string
    {
        if ($path === '' && $allowEmpty) {
            return '';
        }
        if ($path === '/' && $allowEmpty) {
            return '';
        }
        if ($path === '' || !str_starts_with($path, '/')
            || preg_match('//u', $path) !== 1
            || preg_match('/[\x00-\x20\x7f\\\\?#%<>"\x60]/u', $path) !== 0
            || str_contains($path, '//')
        ) {
            throw new AssetException('The public asset URL prefix is invalid.');
        }
        $segments = explode('/', trim($path, '/'));
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new AssetException('The public asset URL prefix contains an unsafe segment.');
            }
        }

        return '/' . implode('/', $segments);
    }
}
