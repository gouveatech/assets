<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

use JsonException;

/** A browser ImportMap serialized as safe JSON and optionally rendered with a CSP nonce. */
final class ImportMap
{
    /** @var array<string, string> */
    private readonly array $imports;

    /** @param array<array-key, mixed> $imports */
    public function __construct(array $imports)
    {
        $checked = [];
        foreach ($imports as $specifier => $url) {
            if (!is_string($specifier) || !is_string($url)) {
                throw new AssetException('Import map entries must be string pairs.');
            }
            try {
                AssetDefinition::assertName($specifier);
            } catch (\InvalidArgumentException) {
                throw new AssetException('An import map specifier is invalid.');
            }
            self::assertSafeUrl($url);
            $checked[$specifier] = $url;
        }
        ksort($checked, SORT_STRING);
        $this->imports = $checked;
    }

    /** @return array<string, string> */
    public function imports(): array
    {
        return $this->imports;
    }

    public function toJson(): string
    {
        try {
            return json_encode(
                ['imports' => (object) $this->imports],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
                    | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
            );
        } catch (JsonException) {
            throw new AssetException('The import map could not be encoded.');
        }
    }

    public function scriptTag(string $nonce): string
    {
        self::assertValidNonce($nonce);
        $escapedNonce = htmlspecialchars($nonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<script type="importmap" nonce="' . $escapedNonce . '">' . $this->toJson() . '</script>';
    }

    public static function assertValidNonce(string $nonce): void
    {
        if (preg_match('/\A[A-Za-z0-9+\/]{16,256}={0,2}\z/D', $nonce) !== 1) {
            throw new AssetException('A valid CSP nonce is required.');
        }
    }

    private static function assertSafeUrl(string $url): void
    {
        if ($url === '' || strlen($url) > 2048
            || preg_match('//u', $url) !== 1
            || preg_match('/[\x00-\x20\x7f<>"\'\x60\\\\%]/u', $url) !== 0
            || str_contains($url, '?') || str_contains($url, '#')
        ) {
            throw new AssetException('An import map URL is invalid.');
        }
        if (str_starts_with($url, '//')) {
            throw new AssetException('An import map URL must not be protocol-relative.');
        }
        if (str_starts_with($url, '/')) {
            foreach (explode('/', trim($url, '/')) as $segment) {
                if ($segment === '' || $segment === '.' || $segment === '..') {
                    throw new AssetException('An import map URL contains an unsafe path segment.');
                }
            }
            return;
        }

        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || $host === '' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*\z/D', $host) !== 1
        ) {
            throw new AssetException('An import map URL must be a safe same-origin path or HTTPS URL.');
        }
        foreach (explode('/', trim((string) ($parts['path'] ?? ''), '/')) as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new AssetException('An import map URL contains an unsafe path segment.');
            }
        }
    }
}
