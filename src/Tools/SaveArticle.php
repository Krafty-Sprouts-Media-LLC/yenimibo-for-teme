<?php

/**
 * The save-article tool: adds an article, or updates one sent before.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Yenimibo\Tools;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\HtmlToDocument;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Media\MediaRef;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;

/**
 * A part left out of the call is left as it is on an update. Teme runs the
 * tool in one transaction, so a refusal part-way writes nothing.
 *
 * @since 0.1.0
 */
final readonly class SaveArticle implements PreviewsChanges, ToolHandler
{
    private const string CATEGORY = 'category';

    private const string TAG = 'tag';

    public function __construct(
        private ContentReader $reader,
        private ContentWriter $writer,
        private HtmlToDocument $html,
        private SiteInfo $site,
    ) {}

    /**
     * Teme previews again before the run and refuses when the two differ, so
     * this names only what the call itself says.
     */
    public function preview(ToolCall $call): ToolPreview
    {
        $title = mb_strimwidth((string) $call->input['title'], 0, 200, '…');
        $id = $call->input['id'] ?? null;

        if ($id === null) {
            return new ToolPreview('Adds one article.', [new ToolChange(ToolChange::CREATE, 'Add “'.$title.'”')]);
        }

        $this->existing($call);

        return new ToolPreview('Updates one article.', [new ToolChange(ToolChange::UPDATE, 'Update “'.$title.'”', $id)]);
    }

    public function run(ToolCall $call): ToolResult
    {
        $notes = [];
        $created = ! isset($call->input['id']);
        $item = $created ? $this->create($call, $notes) : $this->update($call, $notes);

        if (($call->input['status'] ?? 'draft') === 'published') {
            $item = $this->writer->publish($item, $call->personId);
            $waiting = false;
        } else {
            $waiting = $item->status === 'published';
        }

        return new ToolResult($created ? 'Added the article.' : 'Updated the article.', [
            'id' => $item->id,
            'created' => $created,
            'status' => $item->status,
            'waiting' => $waiting,
            ...($item->url === null ? [] : ['url' => $item->url]),
            // To replace once Teme answers an item's edit address (temecms/teme#1302).
            'edit_url' => $this->site->address().'/admin/content/'.$item->id.'/edit',
            'notes' => $notes,
        ]);
    }

    /**
     * @param  list<string>  $notes
     */
    private function create(ToolCall $call, array &$notes): ItemRef
    {
        $input = $call->input;

        $item = $this->writer->create(new NewItem(
            type: $input['type'] ?? 'post',
            title: $input['title'],
            body: $this->html->convert($input['html']),
            fields: self::fields($input),
            terms: self::terms($input),
            featuredImage: self::image($input),
            language: $input['language'] ?? null,
            translationOf: $input['translation_of'] ?? null,
            credits: isset($input['author']) ? [$input['author']] : [],
            intoReview: ($input['status'] ?? 'draft') === 'review',
        ), $call->personId);

        $item = $this->keyword($item, $call);

        return isset($input['slug']) ? $this->slug($item, $input['slug'], $call->personId, $notes) : $item;
    }

    /**
     * @param  list<string>  $notes
     */
    private function update(ToolCall $call, array &$notes): ItemRef
    {
        $input = $call->input;
        $now = $this->existing($call);
        $fields = self::fields($input);

        $item = $this->writer->change($now->item, new ItemChanges(
            title: $input['title'],
            body: $this->html->convert($input['html']),
            fields: $fields === [] ? null : $fields,
            featuredImage: self::image($input),
            credits: isset($input['author']) ? [$input['author']] : null,
            own: isset($input['focus_keyword']) ? ['focus_keyword' => $input['focus_keyword']] : null,
        ), $call->personId);

        // Coming soon: changing an update's categories and tags. Teme removes the terms of every
        // other taxonomy when one is given (temecms/teme#1305); pass self::terms($input) once it doesn't.
        if (self::terms($input) !== []) {
            $notes[] = 'The categories and tags were left as they are: they can’t be changed on an update yet.';
        }

        // Coming soon: putting an existing article in review (temecms/teme#1299).
        if (($input['status'] ?? 'draft') === 'review' && $item->status === 'draft') {
            $notes[] = 'The article was updated as a draft: it was not put in review.';
        }

        return isset($input['slug']) && $input['slug'] !== $now->slug
            ? $this->slug($item, $input['slug'], $call->personId, $notes)
            : $item;
    }

    /**
     * The plugin's own field can't be given with a new item, only with a change.
     */
    private function keyword(ItemRef $item, ToolCall $call): ItemRef
    {
        $keyword = trim((string) ($call->input['focus_keyword'] ?? ''));

        return $keyword === ''
            ? $item
            : $this->writer->change($item, new ItemChanges(own: ['focus_keyword' => $keyword]), $call->personId);
    }

    /**
     * Sets the address asked for, or keeps the one Teme made and says so:
     * an address already taken is no reason to lose the article.
     *
     * @param  list<string>  $notes
     */
    private function slug(ItemRef $item, string $slug, string $personId, array &$notes): ItemRef
    {
        try {
            return $this->writer->change($item, new ItemChanges(slug: $slug), $personId);
        } catch (WriteRefused $refused) {
            $notes[] = mb_strimwidth('The address “'.$slug.'” was not used: '.$refused->getMessage(), 0, 500, '…');

            return $item;
        }
    }

    /**
     * @throws ToolRefused
     */
    private function existing(ToolCall $call): ItemSnapshot
    {
        try {
            return $this->reader->draft((string) $call->input['id'], $call->personId);
        } catch (ReadRefused) {
            throw new ToolRefused('The article sent before is no longer there, or this token’s person may not edit it.');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @return array<string, mixed>
     */
    private static function fields(array $input): array
    {
        return isset($input['description']) ? ['meta_description' => $input['description']] : [];
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @return array<string, list<string>>
     */
    private static function terms(array $input): array
    {
        return [
            ...(isset($input['categories']) ? [self::CATEGORY => $input['categories']] : []),
            ...(isset($input['tags']) ? [self::TAG => $input['tags']] : []),
        ];
    }

    /**
     * To replace once a plugin can set an image by its ID (temecms/teme#1301): Teme reads only
     * the ID here, and checks the media item exists.
     *
     * @param  array<string, mixed>  $input
     */
    private static function image(array $input): ?MediaRef
    {
        return isset($input['featured_media'])
            ? new MediaRef($input['featured_media'], 'image', '', '', '', 0, null, null)
            : null;
    }
}
