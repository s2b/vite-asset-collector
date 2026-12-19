<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Asset;

final readonly class AssetFile
{
    private function __construct(
        public string $locator,
        public string $extension,
        public AssetType $type,
    ) {}

    /**
     * @param string $locator Path to a source file
     *                        (e.g. "EXT:sitepackage/Resources/Private/Main.js")
     *                        or a module id that is resolved by a vite plugin
     *                        (e.g. "@vite-plugin-svg-spritemap/client")
     */
    public static function create(string $locator, ?AssetType $type = null): self
    {
        $extension = strtolower(pathinfo($locator, PATHINFO_EXTENSION));
        return new self(
            locator: $locator,
            extension: $extension,
            type: $type ?? AssetType::fromSourceExtension($extension),
        );
    }
}
