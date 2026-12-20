<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/** A compiled asset held in memory until the explicit publication step. */
final class BuiltAsset
{
    public function __construct(
        public readonly AssetRecord $record,
        private readonly string $content,
    ) {
        if (strlen($content) !== $record->size || hash('sha256', $content) !== $record->sha256) {
            throw new AssetException('Compiled asset metadata does not match its bytes.');
        }
    }

    public function content(): string
    {
        return $this->content;
    }
}
