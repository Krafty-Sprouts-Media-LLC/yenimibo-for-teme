<?php

/**
 * The plugin's tools, run as the management API runs them: previewed first
 * when they change things, as the person the token acts for.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 */

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ItemRef;
use Teme\Testing\TemeTestCase;
use Teme\Testing\ToolRun;

uses(TemeTestCase::class);

const ARTICLE = '<h2>Before you go</h2><p>Ferries leave <strong>twice</strong> a day. See <a href="https://example.com/times">the times</a>.</p><ul><li>Bring water</li><li>Bring cash</li></ul><table><thead><tr><th>Route</th><th>Fare</th></tr></thead><tbody><tr><td>North</td><td>5</td></tr></tbody></table>';

beforeEach(function (): void {
    $this->yenimibo = $this->plugin(dirname(__DIR__, 2))->enable();
    $this->editor = $this->person('editor');

    $this->run = fn (array $input = []): ToolRun => $this->yenimibo->tool('save-article', ['title' => 'Ferry guide', 'html' => ARTICLE, ...$input], as: $this->editor);

    $this->save = function (array $input = []): array {
        $run = ($this->run)($input);
        expect($run->refused)->toBeNull($run->summary);

        return $run->output;
    };

    $this->category = function (string $name): string {
        $this->publish("A page about {$name}", options: ['category' => $name]);

        return (string) DB::table('terms')->where('taxonomy', 'category')->where('name', $name)->value('slug');
    };

    $this->item = fn (string $id): object => DB::table('contents')->where('id', $id)->first();

    $this->working = function (string $id): array {
        $revision = DB::table('content_revisions')->where('id', ($this->item)($id)->working_revision_id)->first();

        return [
            'title' => $revision->title,
            'document' => json_decode($revision->document, true),
            'fields' => json_decode($revision->fields, true),
            'terms' => DB::table('terms')->whereIn('id', json_decode($revision->terms, true))->pluck('slug')->sort()->values()->all(),
        ];
    };

    $this->revisions = fn (string $id): int => DB::table('content_revisions')->where('content_id', $id)->count();
});

it('says it is connected', function (): void {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/teme-plugin.json'), true);

    expect($this->yenimibo->tool('status')->output)->toHaveKeys(['version', 'site', 'language'])
        ->and($this->yenimibo->tool('status')->output['version'])->toBe($manifest['version']);
});

it('adds an article with its blocks, address, category, author, image and description, in one revision', function (): void {
    $this->publish('Holds a picture', options: ['image' => true]);
    $image = (string) DB::table('media')->value('id');
    $author = $this->person('author');

    $saved = ($this->save)([
        'slug' => 'ferry-times',
        'description' => 'When the ferries leave.',
        'focus_keyword' => 'ferry times',
        'categories' => [($this->category)('Travel')],
        'author' => (string) $author->id,
        'featured_media' => $image,
    ]);

    expect($saved)->toMatchArray(['created' => true, 'status' => 'draft', 'waiting' => false, 'notes' => []])
        ->and($saved['edit_url'])->toBe(url('/admin/content/'.$saved['id'].'/edit'));

    $working = ($this->working)($saved['id']);
    $fields = (string) json_encode($working['fields']);

    expect(($this->item)($saved['id'])->slug)->toBe('ferry-times')
        ->and($working['title'])->toBe('Ferry guide')
        ->and(array_column($working['document']['content'], 'type'))->toBe(['heading', 'paragraph', 'bulletList', 'table'])
        ->and($working['terms'])->toBe(['travel'])
        ->and($fields)->toContain('When the ferries leave.')->toContain($image)->not->toContain('ferry times')
        ->and(json_encode($working['document'], JSON_UNESCAPED_SLASHES))->toContain('https://example.com/times')
        ->and(DB::table('content_bylines')->join('people', 'people.id', '=', 'person_id')->where('content_id', $saved['id'])->value('people.user_id'))->toEqual($author->id)
        ->and(($this->revisions)($saved['id']))->toBe(1);
});

it('publishes an article, and updates the same one without taking it off the site', function (): void {
    $first = ($this->save)(['slug' => 'ferry-guide', 'status' => 'published']);
    $path = (string) parse_url($first['url'], PHP_URL_PATH);

    expect($first)->toMatchArray(['created' => true, 'status' => 'published', 'waiting' => false])
        ->and($path)->toContain('ferry-guide');

    $again = ($this->save)(['id' => $first['id'], 'title' => 'Ferry guide, corrected']);

    expect($again)->toMatchArray(['id' => $first['id'], 'created' => false, 'status' => 'published', 'waiting' => true])
        ->and(($this->working)($first['id'])['title'])->toBe('Ferry guide, corrected')
        ->and($this->fetch($path)->assertOk()->getContent())->not->toContain('corrected');

    expect(($this->save)(['id' => $first['id'], 'title' => 'Ferry guide, corrected', 'status' => 'published']))
        ->toMatchArray(['id' => $first['id'], 'status' => 'published', 'waiting' => false]);
});

it('changes the category and leaves the tags, and leaves what an update does not name', function (): void {
    $travel = ($this->category)('Travel');
    $sea = ($this->category)('Sea');
    $first = ($this->save)(['slug' => 'kept', 'categories' => [$travel], 'tags' => ['Boats'], 'description' => 'Kept words.', 'focus_keyword' => 'kept phrase']);
    $before = ($this->working)($first['id']);

    ($this->save)(['id' => $first['id'], 'title' => 'New title']);
    $after = ($this->working)($first['id']);

    expect($after['title'])->toBe('New title')
        ->and($after['terms'])->toBe(['boats', 'travel'])
        ->and($after['fields'])->toEqual($before['fields'])
        ->and(($this->item)($first['id'])->slug)->toBe('kept');

    ($this->save)(['id' => $first['id'], 'categories' => [$sea]]);

    expect(($this->working)($first['id'])['terms'])->toBe(['boats', 'sea']);
});

it('keeps an article whose address is taken, and says so', function (): void {
    ($this->save)(['slug' => 'ferry-times']);
    $second = ($this->save)(['title' => 'Another guide', 'slug' => 'ferry-times']);

    expect($second['notes'])->toHaveCount(1)
        ->and($second['notes'][0])->toContain('ferry-times')
        ->and(($this->item)($second['id'])->slug)->toBe('another-guide');
});

it('refuses anything else the site can’t take, and writes nothing', function (array $input): void {
    $before = DB::table('contents')->count();

    expect(($this->run)(['slug' => 'fine', ...$input])->refused)->toBe('refused')
        ->and(DB::table('contents')->count())->toBe($before);
})->with([
    'a language the site does not have' => [['language' => 'pt-BR']],
    'an image that is not there' => [['featured_media' => '01K5Z0F1ED00000000000000ZZ']],
    'an article that is not there' => [['id' => '01k5z0f1ed00000000000000zz']],
]);

it('puts an article in review, new or sent before, and it stays there', function (): void {
    expect(($this->save)(['status' => 'review', 'focus_keyword' => 'ferry times'])['status'])->toBe('review');

    $draft = ($this->save)(['title' => 'Second']);

    expect(($this->save)(['id' => $draft['id'], 'status' => 'review', 'focus_keyword' => 'ferry times'])['status'])->toBe('review')
        ->and(($this->item)($draft['id'])->status)->toBe('review');
});

it('publishes an article only people signed in may read', function (): void {
    $saved = ($this->save)(['slug' => 'staff-only', 'status' => 'published', 'private' => true]);

    expect($saved)->not->toHaveKey('url')
        ->and(($this->item)($saved['id'])->visibility)->toBe('private')
        ->and($this->fetch('/staff-only/')->getStatusCode())->toBe(404);

    ($this->save)(['id' => $saved['id'], 'status' => 'published']);

    expect(($this->item)($saved['id'])->visibility)->toBe('private');
});

it('gives Teme SEO the target keyword, and never replaces one the article has', function (): void {
    $this->plugin(base_path('plugins/seo'))->enable();
    $saved = ($this->save)(['focus_keyword' => 'ferry times']);
    $target = fn (): ?string => ($this->working)($saved['id'])['fields']['plugin_seo']['keyword'] ?? null;

    expect($target())->toBe('ferry times');

    $again = ($this->save)(['id' => $saved['id'], 'focus_keyword' => 'boat fares']);

    expect($target())->toBe('ferry times')->and($again['notes'])->toBe([]);
});

it('tells Telema which keyword an article is for, whatever its headline and address say', function (): void {
    $folder = base_path('plugins/telema');
    require_once $folder.'/tests/Support/FakeTelema.php';
    $telema = new ('KraftySprouts\\Telema\\Tests\\Support\\FakeTelema');
    $this->outbound();
    $this->plugin($folder)->enable()->changeSettings([
        'telema_url' => 'https://'.$telema::HOST,
        'project_id' => 'prj_1',
        'secret' => $telema::SECRET,
    ], agreeHosts: true);
    $telema->keyword('k1', 'ferry times');

    $saved = ($this->save)(['title' => 'The Last Boat Leaves Before Sunset', 'slug' => 'last-boat-before-sunset', 'focus_keyword' => 'Ferry times']);
    expect($telema->links)->toBe([$saved['id'] => 'k1'])->and($saved['notes'])->toBe([]);

    $live = ($this->save)(['title' => 'The Last Boat, Again', 'slug' => 'last-boat-again', 'focus_keyword' => 'ferry times', 'status' => 'published']);
    expect($telema->links)->toBe([$saved['id'] => 'k1', $live['id'] => 'k1'])
        ->and($telema->keywords['k1']['status'])->toBe('published');
})->skip(fn (): bool => ! is_file(base_path('plugins/telema/teme-plugin.json')), 'Telema for Teme isn’t in this copy of Teme.');

it('says whether an article sent before is still there', function (): void {
    $saved = ($this->save)();
    $find = fn (string $id): array => $this->yenimibo->tool('find-article', ['id' => $id], as: $this->editor)->output;

    expect($find($saved['id']))->toMatchArray(['found' => true, 'status' => 'draft'])
        ->and($find('01k5z0f1ed00000000000000zz'))->toBe(['found' => false]);

    $this->trash(new ItemRef($saved['id'], 'post', 'Ferry guide', 'draft', null, 'en'));

    expect($find($saved['id'])['found'])->toBeFalse();
});

it('does no more than the person may', function (): void {
    $run = $this->yenimibo->tool('save-article', ['title' => 'Guide', 'html' => '<p>Hi</p>', 'status' => 'published'], as: $this->person('contributor'));

    expect($run->refused)->toBe('refused')
        ->and(DB::table('contents')->where('type', 'post')->count())->toBe(0);
});

it('is safe in a long-lived worker', function (): void {
    $this->assertWorkerSafe(['/']);
});
