<?php

/**
 * The plugin: hands Teme the tools Yenimibo calls with the site's API key.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Yenimibo;

use KraftySprouts\Yenimibo\Tools\FindArticle;
use KraftySprouts\Yenimibo\Tools\LinkTranslations;
use KraftySprouts\Yenimibo\Tools\SaveArticle;
use KraftySprouts\Yenimibo\Tools\Status;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\HtmlToDocument;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Plugins\PluginActions;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Tools\HasTools;

/**
 * Yenimibo calls these tools through Teme's management API. The key it
 * uses acts as one person of the site, so nothing here can do more than
 * that person may. The plugin keeps nothing, and the only thing it asks
 * for is Teme SEO's target keyword, where that plugin is there.
 *
 * @since 0.1.0
 */
final readonly class Yenimibo implements HasTools, Plugin
{
    public const string VERSION = '0.3.0';

    public function __construct(
        private ContentReader $reader,
        private ContentWriter $writer,
        private HtmlToDocument $html,
        private SiteInfo $site,
        private PluginActions $actions,
    ) {}

    public function register(Hooks $hooks): void {}

    public function tools(): array
    {
        return [
            'status' => new Status($this->site),
            'find-article' => new FindArticle($this->reader),
            'save-article' => new SaveArticle($this->reader, $this->writer, $this->html, $this->site, $this->actions),
            'link-translations' => new LinkTranslations($this->writer),
        ];
    }
}
