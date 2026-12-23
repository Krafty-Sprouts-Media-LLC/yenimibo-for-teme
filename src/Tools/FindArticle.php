<?php

/**
 * The find-article tool: whether an article sent before is still there.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Yenimibo\Tools;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolResult;

final readonly class FindArticle implements ToolHandler
{
    public function __construct(private ContentReader $reader) {}

    public function run(ToolCall $call): ToolResult
    {
        try {
            $item = $this->reader->draft((string) $call->input['id'], $call->personId)->item;
        } catch (ReadRefused) {
            // Deleted, or not this person's to edit: Teme answers both alike.
            return new ToolResult('That article is not there to update.', ['found' => false]);
        }

        return new ToolResult('Found the article.', [
            'found' => true,
            'status' => $item->status,
            ...($item->url === null ? [] : ['url' => $item->url]),
        ]);
    }
}
