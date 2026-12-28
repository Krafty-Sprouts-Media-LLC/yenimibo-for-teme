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
use Teme\Contracts\Plugins\PluginActions;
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
        private PluginActions $actions,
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
        $this->targetKeyword($item, $call);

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
            'edit_url' => $this->site->editAddress($item->id),
            'notes' => $notes,
        ]);
    }

    /**
     * An address already taken is no reason to lose the article: it keeps
     * the one Teme makes from its title, and the notes say so.
     *
     * @param  list<string>  $notes
     */
    private function create(ToolCall $call, array &$notes): ItemRef
    {
        $input = $call->input;
        $slug = $input['slug'] ?? null;
        $body = $this->html->convert($input['html']);

        $create = fn (?string $slug): ItemRef => $this->writer->create(new NewItem(
            type: $input['type'] ?? 'post',
            title: $input['title'],
            body: $body,
            fields: self::fields($input),
            terms: self::terms($input),
            featuredImage: $input['featured_media'] ?? null,
            language: $input['language'] ?? null,
            slug: $slug,
            translationOf: $input['translation_of'] ?? null,
            credits: isset($input['author']) ? [$input['author']] : [],
            intoReview: ($input['status'] ?? 'draft') === 'review',
            own: self::own($input) ?? [],
            private: $input['private'] ?? false,
        ), $call->personId);

        try {
            return $create($slug);
        } catch (WriteRefused $refused) {
            if ($slug === null || $refused->key !== 'slug') {
                throw $refused;
            }

            $notes[] = self::addressNote($slug, $refused);

            return $create(null);
        }
    }

    /**
     * @param  list<string>  $notes
     */
    private function update(ToolCall $call, array &$notes): ItemRef
    {
        $input = $call->input;
        $now = $this->existing($call);
        $slug = isset($input['slug']) && $input['slug'] !== $now->slug ? $input['slug'] : null;
        $body = $this->html->convert($input['html']);

        $change = fn (?string $slug): ItemRef => $this->writer->change($now->item, new ItemChanges(
            title: $input['title'],
            body: $body,
            fields: self::fields($input) ?: null,
            terms: self::terms($input) ?: null,
            featuredImage: $input['featured_media'] ?? null,
            slug: $slug,
            credits: isset($input['author']) ? [$input['author']] : null,
            own: self::own($input),
            private: $input['private'] ?? null,
        ), $call->personId);

        try {
            $item = $change($slug);
        } catch (WriteRefused $refused) {
            if ($slug === null || $refused->key !== 'slug') {
                throw $refused;
            }

            $notes[] = self::addressNote($slug, $refused);
            $item = $change(null);
        }

        return ($input['status'] ?? 'draft') === 'review' && in_array($item->status, ['draft', 'published'], true)
            ? $this->writer->submitForReview($item, $call->personId)
            : $item;
    }

    /**
     * Gives Teme SEO the keyword as the item's target keyword. It refuses
     * when it isn't there, or when the item has one: someone chose it.
     * Neither is worth a note, since the article keeps its own.
     */
    private function targetKeyword(ItemRef $item, ToolCall $call): void
    {
        $keyword = trim((string) ($call->input['focus_keyword'] ?? ''));

        if ($keyword !== '') {
            $this->actions->ask('seo', 'set-keyword', ['itemId' => $item->id, 'keyword' => $keyword], $call->personId);
        }
    }

    private static function addressNote(string $slug, WriteRefused $refused): string
    {
        return mb_strimwidth('The address “'.$slug.'” was not used: '.$refused->getMessage(), 0, 500, '…');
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
     * @param  array<string, mixed>  $input
     *
     * @return array<string, string>|null
     */
    private static function own(array $input): ?array
    {
        return isset($input['focus_keyword']) ? ['focus_keyword' => $input['focus_keyword']] : null;
    }
}
