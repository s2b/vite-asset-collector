<?php

declare(strict_types=1);

namespace Praetorius\ViteAssetCollector\Asset;

use Praetorius\ViteAssetCollector\Asset\Manifest\Manifest;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\TagBuilder;

/**
 * Both methods return the tag to embed the specified icon. The caller may add
 * attributes to and append content to the returned tag before rendering it.
 * A new instance is returned for each call.
 */
interface IconRendererInterface
{
    public function renderDevIcon(Icon $icon, UriInterface $devServerUri, ServerRequestInterface $request): TagBuilder;

    public function renderBuildIcon(Icon $icon, Manifest $manifest, ServerRequestInterface $request): TagBuilder;
}
