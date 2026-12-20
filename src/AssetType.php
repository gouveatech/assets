<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

enum AssetType: string
{
    case Stylesheet = 'stylesheet';
    case JavaScript = 'javascript';
    case Image = 'image';
    case Font = 'font';

    /** @return list<string> */
    public function extensions(): array
    {
        return match ($this) {
            self::Stylesheet => ['css'],
            self::JavaScript => ['js', 'mjs'],
            self::Image => ['avif', 'gif', 'ico', 'jpeg', 'jpg', 'png', 'svg', 'webp'],
            self::Font => ['eot', 'otf', 'ttf', 'woff', 'woff2'],
        };
    }

    public function acceptsExtension(string $extension): bool
    {
        return in_array(strtolower($extension), $this->extensions(), true);
    }

    public function supportsMinification(): bool
    {
        return $this === self::Stylesheet || $this === self::JavaScript;
    }

    public function mimeType(string $extension): string
    {
        $extension = strtolower($extension);

        return match ($this) {
            self::Stylesheet => 'text/css',
            self::JavaScript => 'text/javascript',
            self::Image => match ($extension) {
                'avif' => 'image/avif',
                'gif' => 'image/gif',
                'ico' => 'image/vnd.microsoft.icon',
                'jpeg', 'jpg' => 'image/jpeg',
                'png' => 'image/png',
                'svg' => 'image/svg+xml',
                'webp' => 'image/webp',
                default => throw new AssetException('The image extension is unsupported.'),
            },
            self::Font => match ($extension) {
                'eot' => 'application/vnd.ms-fontobject',
                'otf' => 'font/otf',
                'ttf' => 'font/ttf',
                'woff' => 'font/woff',
                'woff2' => 'font/woff2',
                default => throw new AssetException('The font extension is unsupported.'),
            },
        };
    }
}
