<?php

/**
 * The status tool: which version answers, and the site's name and main language.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Yenimibo\Tools;

use KraftySprouts\Yenimibo\Yenimibo;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolResult;

final readonly class Status implements ToolHandler
{
    public function __construct(private SiteInfo $site) {}

    public function run(ToolCall $call): ToolResult
    {
        // Coming soon: `languages`, every language of the site. Teme has no
        // contract that lists them yet (temecms/teme#1214); add it here and
        // to the manifest's output once SiteInfo does.
        return new ToolResult('Yenimibo is connected.', [
            'version' => Yenimibo::VERSION,
            'site' => $this->site->name(),
            'language' => $this->site->language(),
        ]);
    }
}
