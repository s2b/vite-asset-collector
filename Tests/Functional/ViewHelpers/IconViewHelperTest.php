<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Tests\Functional\ViewHelpers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Praetorius\ViteAssetCollector\Exception\ViteException;
use Praetorius\ViteAssetCollector\Tests\Functional\AbstractViteFunctionalTestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

final class IconViewHelperTest extends AbstractViteFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->get(ExtensionConfiguration::class)->set('vite_asset_collector', [
            'useDevServer' => '0',
            'devServerUri' => 'https://localhost:5173',
            'defaultManifest' => 'fileadmin/Fixtures/SpritemapManifest/.vite/manifest.json',
        ]);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function renderDataProvider(): array
    {
        return [
            'defaultManifest' => [
                'template' => '<vite:icon name="sprite-logo" />',
                'expected' => '<svg aria-hidden="true" width="1em" height="1em"><use href="#sprite-logo" /></svg>',
            ],
            'explicitFile' => [
                'template' => '<vite:icon name="sprite-logo" file="icons.svg" />',
                'expected' => '<svg aria-hidden="true" width="1em" height="1em"><use href="#sprite-logo" /></svg>',
            ],
            'explicitManifest' => [
                'template' => '<vite:icon name="sprite-logo" manifest="fileadmin/Fixtures/SpritemapManifest/.vite/manifest.json" />',
                'expected' => '<svg aria-hidden="true" width="1em" height="1em"><use href="#sprite-logo" /></svg>',
            ],
            'additionalAttributes' => [
                'template' => '<vite:icon name="sprite-logo" class="icon" />',
                'expected' => '<svg aria-hidden="true" width="1em" height="1em" class="icon"><use href="#sprite-logo" /></svg>',
            ],
            'attributesAreEscapedOnce' => [
                'template' => '<vite:icon name="sprite-logo" class="a&b" title="<b>" />',
                'expected' => '<svg aria-hidden="true" width="1em" height="1em" class="a&amp;b" title="&lt;b&gt;"><use href="#sprite-logo" /></svg>',
            ],
            'overrideSize' => [
                'template' => '<vite:icon name="sprite-logo" width="24" height="24" />',
                'expected' => '<svg aria-hidden="true" width="24" height="24"><use href="#sprite-logo" /></svg>',
            ],
            'overrideAriaHidden' => [
                'template' => '<vite:icon name="sprite-logo" aria-hidden="false" />',
                'expected' => '<svg aria-hidden="false" width="1em" height="1em"><use href="#sprite-logo" /></svg>',
            ],
            'childContent' => [
                'template' => '<vite:icon name="sprite-logo" aria-hidden="false" role="img"><title>Logo</title></vite:icon>',
                'expected' => '<svg aria-hidden="false" width="1em" height="1em" role="img"><use href="#sprite-logo" /><title>Logo</title></svg>',
            ],
        ];
    }

    #[Test]
    #[DataProvider('renderDataProvider')]
    public function render(string $template, string $expected): void
    {
        self::assertSame($expected, $this->renderTemplate($template));
    }

    #[Test]
    public function renderPassesFileArgument(): void
    {
        $this->expectException(ViteException::class);
        $this->expectExceptionCode(1690735353);
        $this->renderTemplate('<vite:icon name="sprite-logo" file="nonexistent.svg" />');
    }
}
