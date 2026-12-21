..  include:: /Includes.rst.txt

..  _bestpractices:

==============
Best Practices
==============

..  _project-structure:

Project Structure
=================

It is recommended to put your `package.json` and your `vite.config.js` next to the `composer.json`
in the project root. Vite will be responsible for your whole project, so it makes sense to treat your
frontend dependencies similar to your PHP dependencies.

There are multiple ways to structure your frontend assets in TYPO3 projects. If you want to use the
`Vite plugin <https://github.com/s2b/vite-plugin-typo3/>`__, it is recommended to place all your
frontend assets inside TYPO3 extensions, from where they can automatically get picked up, for
example:

..  directory-tree::

    * :path:`node_modules`
    * :path:`packages`
        * :path:`sitepackage`
            * :path:`Configuration`
                * :file:`ViteEntrypoints.json`
            * :path:`Resources`
                * :path:`Private`
                    * :file:`Main.entry.js`
                    * :file:`Slider.entry.js`
        * :path:`my_custom_ext`
            * :path:`Configuration`
                * :file:`ViteEntrypoints.json`
            * :path:`Resources`
                * :path:`Private`
                    * :file:`MyCustomExt.entry.js`
    * :path:`vendor`
    * :file:`composer.json`
    * :file:`package.json`
    * :file:`vite.config.js`


Different Folder Structures
---------------------------

If you want to put your frontend assets separately, for example in a `frontend/` folder in your project
root, you are better off :ref:`configuring Vite yourself <configuration-vite-manual>` and not using the Vite plugin.
The TYPO3 extension doesn't require a specific folder structure, as long as you take care to set the paths correctly
both in `vite.config.js` and in the extension configuration.

..  _entrypoint-files:

Entrypoint Files
================

It is recommended to name your entrypoint files differently from other asset files to clarify their usage.
It might also make sense to use entrypoint files only to create a collection of assets that should become
one bundle:

..  code-block:: javascript
    :caption: Slider.entry.js

    import "path/to/Slider.js"
    import "swiper/css"
    import "path/to/Slider.css"

..  _glob-imports:

An entrypoint file is usually a JavaScript or TypeScript file, which then imports other assets. However,
it is also possible to use other file types as entrypoints, such as StyleSheets or even SVG images.

Glob Imports
============

It is possible to use `glob patterns <https://en.wikipedia.org/wiki/Glob_(programming)>`__ to import/collect
several assets at once. This can make your setup much more flexible. *Glob* can be used both in
`ViteEntrypoints.json` and in your entrypoint files:

..  code-block:: json
    :caption: sitepackage/Configuration/ViteEntrypoints.json

    [
        "../Resources/Private/*.entry.js"
    ]

In entrypoint files, you can use :javascript:`{ eager: true }` to force Vite to collect everything:

..  code-block:: javascript
    :caption: Main.entry.js

    // Import all CSS files
    import.meta.glob(
        "path/to/*.css",
        { eager: true }
    )

More complex expressions are also possible, like negative patterns:

..  code-block:: javascript
    :caption: Main.entry.js

    // Import everything except Slider
    import.meta.glob([
        "Components/**/*.{css,js}",
        "!**/Organism/Slider/*"
    ], { eager: true })

If you want to split out optional chunks of code (such as big libraries), you can also use Vite's
` dynamic imports <https://vite.dev/guide/features#dynamic-import>`__.

..  _css-preprocessors:

CSS Preprocessors
=================

If you want to use Vite to compile your SCSS or LESS files, you need to install the required JavaScript
libraries as well. No further configuration is necessary.

..  tabs::

    ..  group-tab:: npm

        ..  code-block:: sh

            npm install --save-dev sass-embedded
            npm install --save-dev less
            npm install --save-dev stylus

    ..  group-tab:: pnpm

        ..  code-block:: sh

            pnpm add --save-dev sass-embedded
            pnpm add --save-dev less
            pnpm add --save-dev stylus

    ..  group-tab:: yarn

        ..  code-block:: sh

            yarn add --dev sass-embedded
            yarn add --dev less
            yarn add --dev stylus

..  _aliases:

Referencing Assets in CSS
=========================

If you use the Vite plugin, it automatically registers aliases for each TYPO3 extension, which allows you
to reference other assets (like webfonts, svg images...) easily in your CSS files. This also works for CSS
preprocessors. Each extension gets an `EXT:` alias as well as an `@` alias, for example:

*   `EXT:my_extension` (recommended)
*   `@my_extension`

These can be used both in CSS files and in JavaScript import statements.

..  code-block:: css
    :caption: _Fonts.scss

    @font-face {
        font-family: 'MyFont';
        src: url(
            'EXT:sitepackage/Resources/.../MyFont.eot'
        );
    }

Since the `@` syntax can lead to conflicts with packages in the JavaScript ecosystem, `EXT:` should be
preferred. Automatic `@` aliases can be disabled in the `vite.config.js`:

..  code-block:: javascript
    :caption: vite.config.js

    export default defineConfig({
        plugins: [typo3({ aliases: 'EXT' })],
    });

..  _svg-sprites:

SVG Sprites
===========

Icons can be combined into an SVG sprite with
`vite-plugin-svg-spritemap <https://github.com/SpiriitLabs/vite-plugin-svg-spritemap>`__
and then be embedded with the :ref:`<vite:icon> <viewhelper-icon>` ViewHelper.
Only the icons that are actually used on a page are added to its HTML. This
requires no additional request, and icons can inherit the text color if the
SVG files use `currentColor`.

..  _svg-sprites-vite:

Vite Setup
----------

First, install the Vite plugin:

..  tabs::

    ..  group-tab:: npm

        ..  code-block:: sh

            npm install --save-dev @spiriit/vite-plugin-svg-spritemap

    ..  group-tab:: pnpm

        ..  code-block:: sh

            pnpm add --save-dev @spiriit/vite-plugin-svg-spritemap

    ..  group-tab:: yarn

        ..  code-block:: sh

            yarn add --dev @spiriit/vite-plugin-svg-spritemap

Then add it to your `vite.config.js` and specify which SVG files should be
part of the sprite:

..  code-block:: javascript
    :caption: vite.config.js

    import { defineConfig } from "vite";
    import typo3 from "vite-plugin-typo3";
    import VitePluginSvgSpritemap from "@spiriit/vite-plugin-svg-spritemap";

    export default defineConfig({
        plugins: [
            typo3(),
            VitePluginSvgSpritemap("./packages/sitepackage/Resources/Private/Icons/*.svg", {
                injectSvgOnDev: true,
            }),
        ],
    });

The sprite doesn't need to be imported in an entrypoint file: The plugin adds it to
the build output and to the :file:`manifest.json` file as `spritemap.svg`.

The option `injectSvgOnDev` is required for the Vite dev server: The
ViewHelper then embeds the plugin's client script, which adds the whole sprite
to the page and updates it via hot module replacement if SVG files are added,
changed or removed.

..  _svg-sprites-usage:

Using Icons
-----------

The name of an icon consists of the plugin's prefix `sprite-` and the name of
the SVG file, so :file:`Icons/arrow-right.svg` becomes `sprite-arrow-right`:

..  code-block:: html

    <vite:icon name="sprite-arrow-right" class="icon" />

The icon references the symbol in the sprite, which is added once to the end of
the page:

..  code-block:: html

    <svg aria-hidden="true" width="1em" height="1em" class="icon"><use href="#sprite-arrow-right" /></svg>

Default attributes, accessibility and all arguments are described in the
:ref:`ViewHelper reference <viewhelper-icon>`. In PHP, icons can be rendered
with :ref:`ViteHelper::renderIcon() <php-api-vitehelper-render-icon>`. The way
icons are embedded can be changed by replacing the
:ref:`IconRendererInterface <extending-interfaces-icon-renderer>`.

..  _functional-tests:

Configuration for Functional Tests
==================================

If you use the extension in a project that utilizes `TYPO3's testing framework <https://github.com/TYPO3/testing-framework>`__
to validate the HTML output for certain pages, the following adjustments need to be made:

*   Make sure that `vite_asset_collector` is loaded in your testing setup by adding it to the list in
    :php:`$testExtensionsToLoad`
*   To get a consistent frontend output, it is recommended to use the dev server configuration. Because tests
    are run in `TYPO3_CONTEXT=Testing`, it might be necessary to specify this option explicitly within your testing
    setup:

..  code-block:: php

    $this->get(\TYPO3\CMS\Core\Configuration\ExtensionConfiguration::class)->set('vite_asset_collector', [
        'useDevServer' => '1',
    ]);

    alternatively, you often can provide a vite context via an attribute in the request object:

..  code-block:: php

    $request = (new ServerRequest())
        ->withAttribute('vite.context', new ViteContext(useDevServer: true, devServer: new Uri('https://localhost:5173')));
