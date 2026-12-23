<?php

/**
 * The link-translations tool: joins the versions of one article in several languages.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Yenimibo\Tools;

use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;

final readonly class LinkTranslations implements PreviewsChanges, ToolHandler
{
    public function __construct(private ContentWriter $writer) {}

    public function preview(ToolCall $call): ToolPreview
    {
        return new ToolPreview('Links the language versions of one article.', array_map(
            fn (string $id): ToolChange => new ToolChange(ToolChange::UPDATE, 'Link this article to its other language versions', $id),
            $this->ids($call),
        ));
    }

    public function run(ToolCall $call): ToolResult
    {
        $ids = $this->ids($call);
        $this->writer->linkTranslations($ids, $call->personId);

        return new ToolResult('Linked the language versions.', ['linked' => count($ids)]);
    }

    /**
     * @return list<string>
     *
     * @throws ToolRefused
     */
    private function ids(ToolCall $call): array
    {
        $ids = array_values(array_unique($call->input['ids']));

        if (count($ids) < 2) {
            throw new ToolRefused('Linking language versions takes at least two articles.');
        }

        return $ids;
    }
}
