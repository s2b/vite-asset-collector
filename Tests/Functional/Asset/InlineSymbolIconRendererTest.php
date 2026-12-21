<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Tests\Functional\Asset;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Praetorius\ViteAssetCollector\Asset\Icon;
use Praetorius\ViteAssetCollector\Asset\IconRendererInterface;
use Praetorius\ViteAssetCollector\Asset\Manifest\ManifestFactory;
use Praetorius\ViteAssetCollector\Exception\ViteException;
use Praetorius\ViteAssetCollector\Tests\Functional\AbstractViteFunctionalTestCase;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Page\PageRenderer;

final class InlineSymbolIconRendererTest extends AbstractViteFunctionalTestCase
{
    private const MANIFEST = 'fileadmin/Fixtures/SpritemapManifest/.vite/manifest.json';
    private const ICON_TAG = '<svg aria-hidden="true" width="1em" height="1em"><use href="#sprite-logo" /></svg>';
    private const LOGO_SYMBOL = '<svg width="0" height="0" aria-hidden="true" focusable="false"><symbol id="sprite-logo" viewBox="0 0 16 16"><rect width="16" height="16" fill="currentColor"/></symbol></svg>';
    // Definitions within the symbol (e.g. gradients) need to be kept
    private const GRADIENT_SYMBOL = '<svg width="0" height="0" aria-hidden="true" focusable="false"><symbol id="sprite-gradient" viewBox="0 0 24 24"><defs><linearGradient id="sprite-gradient__g"><stop offset="0" stop-color="red"/><stop offset="1" stop-color="blue"/></linearGradient></defs><circle cx="12" cy="12" r="10" fill="url(#sprite-gradient__g)"/></symbol></svg>';

    /**
     * @return array<string, array{Icon}>
     */
    public static function renderBuildIconDataProvider(): array
    {
        return [
            'default spritemap' => [Icon::create('sprite-logo')],
            'custom spritemap' => [Icon::create('sprite-logo', 'icons.svg')],
        ];
    }

    #[Test]
    #[DataProvider('renderBuildIconDataProvider')]
    public function renderBuildIcon(Icon $icon): void
    {
        $subject = $this->get(IconRendererInterface::class);
        $manifest = $this->get(ManifestFactory::class)->createFromFilePath(self::MANIFEST);
        $tag = $subject->renderBuildIcon($icon, $manifest, $this->createRequest());
        self::assertSame(self::ICON_TAG, $tag->render());
        self::assertSame([self::LOGO_SYMBOL], $this->get(PageRenderer::class)->getState()['footerData']);
        self::assertSame([], $this->get(AssetCollector::class)->getJavaScripts());
    }

    #[Test]
    public function renderBuildIconOnlyAddsUsedSymbolsOnce(): void
    {
        $subject = $this->get(IconRendererInterface::class);
        $manifest = $this->get(ManifestFactory::class)->createFromFilePath(self::MANIFEST);
        foreach (['sprite-logo', 'sprite-gradient', 'sprite-logo'] as $name) {
            $subject->renderBuildIcon(Icon::create($name), $manifest, $this->createRequest());
        }
        self::assertSame([self::LOGO_SYMBOL, self::GRADIENT_SYMBOL], $this->get(PageRenderer::class)->getState()['footerData']);
    }

    #[Test]
    public function renderBuildIconReturnsNewTagForEachCall(): void
    {
        $subject = $this->get(IconRendererInterface::class);
        $manifest = $this->get(ManifestFactory::class)->createFromFilePath(self::MANIFEST);
        $first = $subject->renderBuildIcon(Icon::create('sprite-logo'), $manifest, $this->createRequest());
        $first->addAttribute('class', 'modified');
        $first->setContent($first->getContent() . '<title>Logo</title>');
        self::assertSame(
            self::ICON_TAG,
            $subject->renderBuildIcon(Icon::create('sprite-logo'), $manifest, $this->createRequest())->render(),
        );
    }

    /**
     * @return array<string, array{Icon, int}>
     */
    public static function renderBuildIconThrowsExceptionDataProvider(): array
    {
        return [
            'unknown icon' => [Icon::create('sprite-nonexistent'), 1797697172],
            'spritemap not in manifest' => [Icon::create('sprite-logo', 'nonexistent.svg'), 1690735353],
            'missing spritemap file' => [Icon::create('sprite-logo', 'missing.svg'), 1797697173],
            'invalid spritemap file' => [Icon::create('broken', 'invalid.svg'), 1797697174],
            'empty spritemap file' => [Icon::create('sprite-logo', 'empty.svg'), 1797697174],
        ];
    }

    #[Test]
    #[DataProvider('renderBuildIconThrowsExceptionDataProvider')]
    public function renderBuildIconThrowsException(Icon $icon, int $expectedExceptionCode): void
    {
        $subject = $this->get(IconRendererInterface::class);
        $manifest = $this->get(ManifestFactory::class)->createFromFilePath(self::MANIFEST);
        $this->expectException(ViteException::class);
        $this->expectExceptionCode($expectedExceptionCode);
        $subject->renderBuildIcon($icon, $manifest, $this->createRequest());
    }

    #[Test]
    public function renderDevIcon(): void
    {
        $subject = $this->get(IconRendererInterface::class);
        $tag = $subject->renderDevIcon(Icon::create('sprite-logo'), new Uri('https://localhost:5173'), $this->createRequest());
        self::assertSame(self::ICON_TAG, $tag->render());
        self::assertSame([], $this->get(PageRenderer::class)->getState()['footerData']);
        $javaScripts = $this->get(AssetCollector::class)->getJavaScripts();
        self::assertSame(
            'https://localhost:5173/@vite-plugin-svg-spritemap/client',
            $javaScripts['vite:@vite-plugin-svg-spritemap/client']['source'],
        );
    }
}
