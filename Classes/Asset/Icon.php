<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Asset;

final readonly class Icon
{
    /**
     * Default value of vite-plugin-svg-spritemap's "output.name" option, which is
     * used as identifier of the sprite in the manifest file
     */
    public const DEFAULT_SPRITEMAP = 'spritemap.svg';

    private function __construct(
        public string $name,
        public AssetFile $file,
    ) {}

    /**
     * @param string $name Name of the icon within the SVG file, e.g. the id of a symbol in an SVG sprite
     * @param AssetFile|string $file Identifier of the SVG file in the manifest file, e.g. an SVG sprite
     */
    public static function create(
        string $name,
        AssetFile|string $file = self::DEFAULT_SPRITEMAP,
    ): self {
        return new self(
            name: $name,
            file: $file instanceof AssetFile ? $file : AssetFile::create($file),
        );
    }
}
