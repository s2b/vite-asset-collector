<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Tests\Unit\Asset;

use PHPUnit\Framework\Attributes\Test;
use Praetorius\ViteAssetCollector\Asset\AssetType;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AssetTypeTest extends UnitTestCase
{
    #[Test]
    public function missingExtensionIsUnknownForOutputFiles(): void
    {
        self::assertSame(AssetType::Other, AssetType::fromFileExtension(''));
    }

    #[Test]
    public function missingExtensionIsScriptForSourceFiles(): void
    {
        self::assertSame(AssetType::Script, AssetType::fromSourceExtension(''));
    }

    #[Test]
    public function sourceExtensionFallsBackToFileExtension(): void
    {
        self::assertSame(AssetType::Css, AssetType::fromSourceExtension('scss'));
        self::assertSame(AssetType::Svg, AssetType::fromSourceExtension('svg'));
        self::assertSame(AssetType::Other, AssetType::fromSourceExtension('txt'));
    }
}
