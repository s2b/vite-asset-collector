<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Tests\Functional\Asset;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Praetorius\ViteAssetCollector\Asset\Asset;
use Praetorius\ViteAssetCollector\Asset\AssetRenderer;
use Praetorius\ViteAssetCollector\Asset\Embedding\ContentSecurityMode;
use Praetorius\ViteAssetCollector\Asset\Embedding\CssEmbedding;
use Praetorius\ViteAssetCollector\Asset\Embedding\FontPreloading;
use Praetorius\ViteAssetCollector\Asset\Embedding\ImagePreloading;
use Praetorius\ViteAssetCollector\Asset\Embedding\ScriptEmbedding;
use Praetorius\ViteAssetCollector\Asset\Manifest\ManifestFactory;
use Praetorius\ViteAssetCollector\Exception\ViteException;
use Praetorius\ViteAssetCollector\Tests\Functional\AbstractViteFunctionalTestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\DocType;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;

final class AssetRendererTest extends AbstractViteFunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/vite_asset_collector',
        'typo3conf/ext/vite_asset_collector/Tests/Fixtures/test_extension',
    ];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/vite_asset_collector/Tests/Fixtures/test_extension' => 'typo3conf/ext/symlink_extension',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function renderDevAssetDataProvider(): array
    {
        return [
            'withoutPriority' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withPriority' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    scriptEmbedding: new ScriptEmbedding(
                        priority: true,
                    ),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withAttributes' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    scriptEmbedding: new ScriptEmbedding(
                        async: true,
                        additionalAttributes: ['otherAttribute' => 'otherValue'],
                    ),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module', 'async' => 'async', 'otherAttribute' => 'otherValue'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'classicScriptIsEmbeddedAsModule' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    scriptEmbedding: new ScriptEmbedding(module: false, defer: true),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'moduleIdFromVitePlugin' => [
                'asset' => Asset::create(
                    entry: '@vite-plugin-svg-spritemap/client',
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:@vite-plugin-svg-spritemap/client' => [
                        'source' => 'https://localhost:5173/@vite-plugin-svg-spritemap/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'nomoduleIsSkipped' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    scriptEmbedding: new ScriptEmbedding(module: false, nomodule: true),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
            ],
            'ignoredScriptIsEmbeddedForCss' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'ignoredScriptAndCssIsSkipped' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    cssEmbedding: new CssEmbedding(ignore: true),
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
            ],
            'ignoredCssEntrypointIsSkipped' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.css',
                    cssEmbedding: new CssEmbedding(ignore: true),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
            ],
            'withExtPath' => [
                'asset' => Asset::create(
                    entry: 'EXT:test_extension/Resources/Private/JavaScript/Main.js',
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:typo3conf/ext/test_extension/Resources/Private/JavaScript/Main.js' => [
                        'source' => 'https://localhost:5173/typo3conf/ext/test_extension/Resources/Private/JavaScript/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withSymlinkedExtPath' => [
                'asset' => Asset::create(
                    entry: 'typo3conf/ext/symlink_extension/Resources/Private/JavaScript/Main.js',
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:typo3conf/ext/symlink_extension/Resources/Private/JavaScript/Main.js' => [
                        'source' => 'https://localhost:5173/typo3conf/ext/symlink_extension/Resources/Private/JavaScript/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withCssEntrypoint' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.css',
                    cssEmbedding: new CssEmbedding(
                        media: 'screen',
                        additionalAttributes: ['otherAttribute' => 'otherValue'],
                    ),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedDevStyleSheets' => [
                    'vite:path/to/Main.css' => [
                        'source' => 'https://localhost:5173/path/to/Main.css',
                        'attributes' => ['media' => 'screen', 'otherAttribute' => 'otherValue'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withCssEntrypointWithoutPriority' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.css',
                    cssEmbedding: new CssEmbedding(
                        priority: false,
                        media: 'screen',
                        additionalAttributes: ['otherAttribute' => 'otherValue'],
                    ),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedDevStyleSheets' => [
                    'vite:path/to/Main.css' => [
                        'source' => 'https://localhost:5173/path/to/Main.css',
                        'attributes' => ['media' => 'screen', 'otherAttribute' => 'otherValue'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withInlineCss' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.css',
                    cssEmbedding: new CssEmbedding(inline: true),
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedDevStyleSheets' => [
                    'vite:path/to/Main.css' => [
                        'source' => 'https://localhost:5173/path/to/Main.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withCsp' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    csp: ContentSecurityMode::Enabled,
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, self::cspOptionName() => true],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, self::cspOptionName() => true],
                    ],
                ],
            ],
            'withCspForCssEntrypoint' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.css',
                    csp: ContentSecurityMode::Enabled,
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, self::cspOptionName() => true],
                    ],
                ],
                'expectedDevStyleSheets' => [
                    'vite:path/to/Main.css' => [
                        'source' => 'https://localhost:5173/path/to/Main.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, self::cspOptionName() => true],
                    ],
                ],
            ],
            'withoutCsp' => [
                'asset' => Asset::create(
                    entry: 'path/to/Main.js',
                    csp: ContentSecurityMode::Disabled,
                ),
                'devServerUri' => new Uri('https://localhost:5173'),
                'expectedDevJavaScripts' => [
                    'vite' => [
                        'source' => 'https://localhost:5173/@vite/client',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true],
                    ],
                    'vite:path/to/Main.js' => [
                        'source' => 'https://localhost:5173/path/to/Main.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed[]> $expectedDevJavaScripts
     * @param array<string, mixed[]> $expectedDevStyleSheets
     */
    #[Test]
    #[DataProvider('renderDevAssetDataProvider')]
    public function renderDevAsset(
        Asset $asset,
        UriInterface $devServerUri,
        ?ServerRequestInterface $request = null,
        array $expectedDevJavaScripts = [],
        array $expectedDevStyleSheets = [],
    ): void {
        /** @var PageRenderer */
        $pageRenderer = $this->get(PageRenderer::class);
        /** @var AssetCollector */
        $assetCollector = $this->get(AssetCollector::class);
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $assetRenderer->renderDevAsset($asset, $devServerUri, $this->createRequest($request));
        self::assertSame($expectedDevJavaScripts, $assetCollector->getJavaScripts(), 'javaScripts');
        self::assertSame($expectedDevStyleSheets, $assetCollector->getStyleSheets(), 'styleSheets');
        $headerDataAccessor = (new \ReflectionClass(PageRenderer::class))->getProperty('headerData');
        self::assertSame([], $headerDataAccessor->getValue($pageRenderer));
    }

    #[Test]
    public function renderDevAssetWithUnsupportedTypeThrowsException(): void
    {
        $this->expectException(ViteException::class);
        $this->expectExceptionCode(1794135659);
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $assetRenderer->renderDevAsset(
            Asset::create(entry: 'path/to/Image.svg'),
            new Uri('https://localhost:5173'),
            $this->createRequest(),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function renderBuildAssetDataProvider(): array
    {
        return [
            'withoutCss' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(ignore: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withCss' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(media: 'print', disabled: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print', 'disabled' => 'disabled'])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css',
                        'attributes' => ['media' => 'print', 'disabled' => 'disabled'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withAttributes' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(media: 'print', disabled: true),
                    scriptEmbedding: new ScriptEmbedding(
                        async: true,
                        additionalAttributes: ['otherAttribute' => 'otherValue'],
                    ),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module', 'async' => 'async', 'otherAttribute' => 'otherValue'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print', 'disabled' => 'disabled'])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css',
                        'attributes' => ['media' => 'print', 'disabled' => 'disabled'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'onlyCss' => [
                'manifestFile' => 'fileadmin/Fixtures/OnlyCssManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.scss',
                    cssEmbedding: new CssEmbedding(media: 'print', disabled: true),
                ),
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/OnlyCssManifest/assets/Main-4483b920.css:' . md5(serialize(['media' => 'print', 'disabled' => 'disabled'])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/OnlyCssManifest/assets/Main-4483b920.css',
                        'attributes' => ['media' => 'print', 'disabled' => 'disabled'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'onlyCssIgnored' => [
                'manifestFile' => 'fileadmin/Fixtures/OnlyCssManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.scss',
                    cssEmbedding: new CssEmbedding(ignore: true),
                ),
                'expectedStyleSheets' => [],
            ],
            'withCssAndPriority' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(priority: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withExtPath' => [
                'manifestFile' => 'fileadmin/Fixtures/ExtPathManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'EXT:test_extension/Resources/Private/JavaScript/Main.js',
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ExtPathManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ExtPathManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withImportedJs' => [
                'manifestFile' => 'fileadmin/Fixtures/ImportJs/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="modulepreload" href="fileadmin/Fixtures/ImportJs/assets/Shared-To-v4Zbq.js">',
                ],
            ],
            'withSpecialCharactersInPreloadedFiles' => [
                'manifestFile' => 'fileadmin/Fixtures/SpecialCharacters/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/SpecialCharacters/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/SpecialCharacters/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="modulepreload" href="fileadmin/Fixtures/SpecialCharacters/assets/Shared&amp;1-To-v4Zbq.js">',
                    '<link rel="preload" href="fileadmin/Fixtures/SpecialCharacters/assets/Font&amp;1-57f5650e.woff2" as="font" type="font/woff2" crossorigin="anonymous">',
                ],
            ],
            'withImportedJsAndCss' => [
                'manifestFile' => 'fileadmin/Fixtures/ImportJsAndCss/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(media: 'print', disabled: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css:' . md5(serialize(['media' => 'print', 'disabled' => 'disabled'])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css',
                        'attributes' => ['media' => 'print', 'disabled' => 'disabled'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                    'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print', 'disabled' => 'disabled'])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css',
                        'attributes' => ['media' => 'print', 'disabled' => 'disabled'],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="modulepreload" href="fileadmin/Fixtures/ImportJsAndCss/assets/Shared-To-v4Zbq.js">',
                ],
            ],
            'withImportedJsAsClassicScript' => [
                'manifestFile' => 'fileadmin/Fixtures/ImportJs/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(module: false, async: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js',
                        'attributes' => ['async' => 'async'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/ImportJs/assets/Shared-To-v4Zbq.js" as="script">',
                ],
            ],
            'withImportedJsAsAsyncModule' => [
                'manifestFile' => 'fileadmin/Fixtures/ImportJs/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(async: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module', 'async' => 'async'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="modulepreload" href="fileadmin/Fixtures/ImportJs/assets/Shared-To-v4Zbq.js">',
                ],
            ],
            'withImportedJsWithoutPreload' => [
                'manifestFile' => 'fileadmin/Fixtures/ImportJs/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(preloadImports: false),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJs/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
            ],
            'withInlineCss' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(media: 'print', inline: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedInlineStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print'])) => [
                        'source' => ".main{color:red;}\n",
                        'attributes' => ['media' => 'print'],
                        'options' => ['external' => true, 'priority' => true],
                    ],
                ],
            ],
            'withInlineCssWithoutPriority' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(media: 'print', inline: true, priority: false),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedInlineStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print'])) => [
                        'source' => ".main{color:red;}\n",
                        'attributes' => ['media' => 'print'],
                        'options' => ['external' => true],
                    ],
                ],
            ],
            'withInlineCssAndPathRewrite' => [
                'manifestFile' => 'fileadmin/Fixtures/DefaultManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Default.js',
                    cssEmbedding: new CssEmbedding(inline: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/DefaultManifest/assets/Default-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/DefaultManifest/assets/Default-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedInlineStyleSheets' => [
                    'vite:fileadmin/Fixtures/DefaultManifest/assets/Default-973bb662.css:' . md5(serialize([])) => [
                        'source' => "body{background:url('fileadmin/Fixtures/DefaultManifest/assets/./typo3-57f5650e.svg');}\n",
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/DefaultManifest/assets/dummy-57f5650e.woff2" as="font" type="font/woff2" crossorigin="anonymous">',
                ],
            ],
            'preloadSpecificFontFormats' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                    fontPreloading: new FontPreloading(formats: ['woff2', 'WOFF']),
                ),
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ReferencedAssets/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ReferencedAssets/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Font-57f5650e.woff2" as="font" type="font/woff2" crossorigin="anonymous">',
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Font-57f5650e.woff" as="font" type="font/woff" crossorigin="anonymous">',
                ],
            ],
            'preloadAllImageFormats' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                    fontPreloading: new FontPreloading(preload: false),
                    imagePreloading: new ImagePreloading(preload: true),
                ),
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ReferencedAssets/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ReferencedAssets/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Image-57f5650e.svg" as="image" type="image/svg+xml">',
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Image-57f5650e.png" as="image" type="image/png">',
                ],
            ],
            'preloadSpecificImageFormats' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                    fontPreloading: new FontPreloading(preload: false),
                    imagePreloading: new ImagePreloading(preload: true, formats: ['svg']),
                ),
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ReferencedAssets/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ReferencedAssets/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Image-57f5650e.svg" as="image" type="image/svg+xml">',
                ],
            ],
            'noPreloadingIfNothingIsEmbedded' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                    cssEmbedding: new CssEmbedding(ignore: true),
                    imagePreloading: new ImagePreloading(preload: true),
                ),
            ],
            'preloadingWithIgnoredCssOfScriptEntry' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    cssEmbedding: new CssEmbedding(ignore: true),
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ReferencedAssets/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ReferencedAssets/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Font-57f5650e.woff2" as="font" type="font/woff2" crossorigin="anonymous">',
                ],
            ],
            'preloadingWithCssEntry' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Styles.css',
                    scriptEmbedding: new ScriptEmbedding(ignore: true),
                ),
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ReferencedAssets/assets/Styles-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ReferencedAssets/assets/Styles-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                    ],
                ],
                'expectedPreloadTags' => [
                    '<link rel="preload" href="fileadmin/Fixtures/ReferencedAssets/assets/Font-57f5650e.woff2" as="font" type="font/woff2" crossorigin="anonymous">',
                ],
            ],
            'noPreloadingWithIgnoredCssEntry' => [
                'manifestFile' => 'fileadmin/Fixtures/ReferencedAssets/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Styles.css',
                    cssEmbedding: new CssEmbedding(ignore: true),
                ),
            ],
            'withCsp' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    csp: ContentSecurityMode::Enabled,
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true, self::cspOptionName() => true],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true, self::cspOptionName() => true],
                    ],
                ],
            ],
            'withoutCsp' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(
                    entry: 'Main.js',
                    csp: ContentSecurityMode::Disabled,
                ),
                'expectedJavaScripts' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js' => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                        'attributes' => ['type' => 'module'],
                        'options' => ['external' => true],
                    ],
                ],
                'expectedStyleSheets' => [
                    'vite:fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css:' . md5(serialize([])) => [
                        'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ValidManifest/assets/Main-973bb662.css',
                        'attributes' => [],
                        'options' => ['external' => true, 'priority' => true],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed[]> $expectedJavaScripts
     * @param array<string, mixed[]> $expectedStyleSheets
     * @param array<string, mixed[]> $expectedInlineStyleSheets
     * @param string[] $expectedPreloadTags
     */
    #[Test]
    #[DataProvider('renderBuildAssetDataProvider')]
    public function renderBuildAsset(
        string $manifestFile,
        Asset $asset,
        ?ServerRequestInterface $request = null,
        array $expectedJavaScripts = [],
        array $expectedStyleSheets = [],
        array $expectedInlineStyleSheets = [],
        array $expectedPreloadTags = [],
    ): void {
        /** @var PageRenderer */
        $pageRenderer = $this->get(PageRenderer::class);
        /** @var AssetCollector */
        $assetCollector = $this->get(AssetCollector::class);
        /** @var ManifestFactory */
        $manifestFactory = $this->get(ManifestFactory::class);
        $manifest = $manifestFactory->createFromFilePath($manifestFile);
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $assetRenderer->renderBuildAsset($asset, $manifest, $this->createRequest($request));
        self::assertSame($expectedJavaScripts, $assetCollector->getJavaScripts(), 'javaScripts');
        self::assertSame($expectedStyleSheets, $assetCollector->getStyleSheets(), 'styleSheets');
        self::assertSame($expectedInlineStyleSheets, $assetCollector->getInlineStyleSheets(), 'inlineStyleSheets');
        $headerDataAccessor = (new \ReflectionClass(PageRenderer::class))->getProperty('headerData');
        self::assertSame($expectedPreloadTags, $headerDataAccessor->getValue($pageRenderer));
    }

    #[Test]
    public function renderBuildAssetWithXhtmlDocType(): void
    {
        $pageRenderer = $this->get(PageRenderer::class);
        // TODO remove version switch when support for TYPO3 v13 is dropped
        if ((new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion() < 14) {
            $pageRenderer->setDocType(DocType::xhtmlStrict);
        }
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setConfigArray(['doctype' => 'xhtml_strict']);
        $request = $this->createRequest((new ServerRequest())->withAttribute('frontend.typoscript', $frontendTypoScript));

        $manifest = $this->get(ManifestFactory::class)->createFromFilePath('fileadmin/Fixtures/SpecialCharacters/.vite/manifest.json');
        $this->get(AssetRenderer::class)->renderBuildAsset(Asset::create(entry: 'Main.js'), $manifest, $request);

        self::assertSame(
            [
                '<link rel="modulepreload" href="fileadmin/Fixtures/SpecialCharacters/assets/Shared&amp;1-To-v4Zbq.js" />',
                '<link rel="preload" href="fileadmin/Fixtures/SpecialCharacters/assets/Font&amp;1-57f5650e.woff2" as="font" type="font/woff2" crossorigin="anonymous" />',
            ],
            (new \ReflectionClass(PageRenderer::class))->getProperty('headerData')->getValue($pageRenderer),
        );
    }

    #[Test]
    public function renderBuildAssetWithSameEntryFromDifferentManifests(): void
    {
        $manifestFactory = $this->get(ManifestFactory::class);
        $assetRenderer = $this->get(AssetRenderer::class);
        $request = $this->createRequest();
        $assetRenderer->renderBuildAsset(
            Asset::create(entry: 'Main.js'),
            $manifestFactory->createFromFilePath('fileadmin/Fixtures/ValidManifest/.vite/manifest.json'),
            $request,
        );
        $assetRenderer->renderBuildAsset(
            Asset::create(entry: 'Main.js'),
            $manifestFactory->createFromFilePath('fileadmin/Fixtures/ImportJs/.vite/manifest.json'),
            $request,
        );
        self::assertSame(
            [
                'vite:fileadmin/Fixtures/ValidManifest/assets/Main-4483b920.js',
                'vite:fileadmin/Fixtures/ImportJs/assets/Main-4483b920.js',
            ],
            array_keys($this->get(AssetCollector::class)->getJavaScripts()),
        );
    }

    #[Test]
    public function renderBuildAssetPreventDuplicates(): void
    {
        $manifestFile = 'fileadmin/Fixtures/ImportJsAndCss/.vite/manifest.json';
        /** @var AssetCollector */
        $assetCollector = $this->get(AssetCollector::class);
        /** @var ManifestFactory */
        $manifestFactory = $this->get(ManifestFactory::class);
        $manifest = $manifestFactory->createFromFilePath($manifestFile);
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $request = $this->createRequest();
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.js'), $manifest, $request);
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Alternative.js'), $manifest, $request);
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.js'), $manifest, $request);
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Alternative.js'), $manifest, $request);
        self::assertSame(
            [
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-4483b920.js' => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Main-4483b920.js',
                    'attributes' => ['type' => 'module'],
                    'options' => ['external' => true, ...self::autoCspForNonInline()],
                ],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Alternative-4483b920.js' => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Alternative-4483b920.js',
                    'attributes' => ['type' => 'module'],
                    'options' => ['external' => true, ...self::autoCspForNonInline()],
                ],
            ],
            $assetCollector->getJavaScripts(),
        );
        self::assertSame(
            [
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css:' . md5(serialize([])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css',
                    'attributes' => [],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css:' . md5(serialize([])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css',
                    'attributes' => [],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Alternative-973bb662.css:' . md5(serialize([])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Alternative-973bb662.css',
                    'attributes' => [],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
            ],
            $assetCollector->getStyleSheets(),
        );
    }

    #[Test]
    public function renderBuildAssetAddDuplicateCssWithDifferentSettings(): void
    {
        $manifestFile = 'fileadmin/Fixtures/ImportJsAndCss/.vite/manifest.json';
        /** @var AssetCollector */
        $assetCollector = $this->get(AssetCollector::class);
        /** @var ManifestFactory */
        $manifestFactory = $this->get(ManifestFactory::class);
        $manifest = $manifestFactory->createFromFilePath($manifestFile);
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $request = $this->createRequest();
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.js', cssEmbedding: new CssEmbedding(media: 'print')), $manifest, $request);
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Alternative.js'), $manifest, $request);
        self::assertSame(
            [
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css:' . md5(serialize(['media' => 'print'])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css',
                    'attributes' => ['media' => 'print'],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print'])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css',
                    'attributes' => ['media' => 'print'],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css:' . md5(serialize([])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css',
                    'attributes' => [],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Alternative-973bb662.css:' . md5(serialize([])) => [
                    'source' => self::rawAssetUriPrefix() . 'fileadmin/Fixtures/ImportJsAndCss/assets/Alternative-973bb662.css',
                    'attributes' => [],
                    'options' => ['external' => true, 'priority' => true, ...self::autoCspForNonInline()],
                ],
            ],
            $assetCollector->getStyleSheets(),
        );
    }

    #[Test]
    public function renderBuildAssetAddsSameCssFileFromDifferentEntriesOnce(): void
    {
        /** @var ManifestFactory */
        $manifestFactory = $this->get(ManifestFactory::class);
        $manifest = $manifestFactory->createFromFilePath('fileadmin/Fixtures/CssEntryImportedByJs/.vite/manifest.json');
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $request = $this->createRequest();
        // Main.js imports Main.css, which is also used as a separate entry point
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.css'), $manifest, $request);
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.js'), $manifest, $request);
        self::assertSame(
            ['vite:fileadmin/Fixtures/CssEntryImportedByJs/assets/Main-973bb662.css:' . md5(serialize([]))],
            array_keys($this->get(AssetCollector::class)->getStyleSheets()),
        );
    }

    #[Test]
    public function renderBuildAssetAddsSameEntryWithDifferentAttributesSeparately(): void
    {
        /** @var ManifestFactory */
        $manifestFactory = $this->get(ManifestFactory::class);
        $manifest = $manifestFactory->createFromFilePath('fileadmin/Fixtures/ImportJsAndCss/.vite/manifest.json');
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $request = $this->createRequest();
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.js', cssEmbedding: new CssEmbedding(media: 'print')), $manifest, $request);
        $assetRenderer->renderBuildAsset(Asset::create(entry: 'Main.js'), $manifest, $request);
        self::assertSame(
            [
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css:' . md5(serialize(['media' => 'print'])) => ['media' => 'print'],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css:' . md5(serialize(['media' => 'print'])) => ['media' => 'print'],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Shared-pjWofKK4.css:' . md5(serialize([])) => [],
                'vite:fileadmin/Fixtures/ImportJsAndCss/assets/Main-973bb662.css:' . md5(serialize([])) => [],
            ],
            array_map(
                fn(array $styleSheet): array => $styleSheet['attributes'],
                $this->get(AssetCollector::class)->getStyleSheets(),
            ),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function addAssetsFromManifestFileErrorHandlingDataProvider(): array
    {
        return [
            'invalidEntry' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(entry: 'Main.css'),
                'exceptionCode' => 1683200524,
            ],
            'nonExistentEntry' => [
                'manifestFile' => 'fileadmin/Fixtures/ValidManifest/.vite/manifest.json',
                'asset' => Asset::create(entry: 'NonExistentEntry.js'),
                'exceptionCode' => 1683200524,
            ],
            'unsupportedEntryType' => [
                'manifestFile' => 'fileadmin/Fixtures/ImageEntry/.vite/manifest.json',
                'asset' => Asset::create(entry: 'Image.svg'),
                'exceptionCode' => 1794135660,
            ],
        ];
    }

    #[Test]
    #[DataProvider('addAssetsFromManifestFileErrorHandlingDataProvider')]
    public function addAssetsFromManifestFileErrorHandling(
        string $manifestFile,
        Asset $asset,
        int $exceptionCode
    ): void {
        $this->expectException(ViteException::class);
        $this->expectExceptionCode($exceptionCode);
        /** @var ManifestFactory */
        $manifestFactory = $this->get(ManifestFactory::class);
        $manifest = $manifestFactory->createFromFilePath($manifestFile);
        /** @var AssetRenderer */
        $assetRenderer = $this->get(AssetRenderer::class);
        $assetRenderer->renderBuildAsset($asset, $manifest, $this->createRequest());
    }
}
