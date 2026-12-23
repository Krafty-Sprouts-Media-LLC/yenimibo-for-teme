<?php

/**
 * The plugin's tools, called as Yenimibo calls them: over the management
 * API, with a key, a preview and then a run.
 *
 * @package KraftySprouts\Yenimibo
 * @since   0.1.0
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Teme\Contracts\Content\ItemRef;
use Teme\Testing\TemeTestCase;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(TemeTestCase::class);

const ARTICLE = '<h2>Before you go</h2><p>Ferries leave <strong>twice</strong> a day. See <a href="https://example.com/times">the times</a>.</p><ul><li>Bring water</li><li>Bring cash</li></ul><table><thead><tr><th>Route</th><th>Fare</th></tr></thead><tbody><tr><td>North</td><td>5</td></tr></tbody></table>';

beforeEach(function (): void {
    $this->plugin(dirname(__DIR__, 2))->enable();
    ManageApiFixture::on(1000);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->headers = ManageApiFixture::headers(ManageApiFixture::key($this->editor, ['site.read', 'media.write', 'tools.run'], name: 'Yenimibo'));

    $this->tool = fn (string $tool, string $step, array $body, ?array $headers = null): TestResponse => $this->postJson("/api/manage/v1/tools/yenimibo/{$tool}/{$step}", $body, $headers ?? $this->headers);

    $this->read = fn (string $tool, array $input = []): array => ($this->tool)($tool, 'run', ['input' => $input])->assertOk()->json('data.output');

    $this->write = function (string $tool, array $input): array {
        $token = ($this->tool)($tool, 'preview', ['input' => $input])->assertOk()->json('data.token');

        return ($this->tool)($tool, 'run', ['input' => $input, 'token' => $token])->assertOk()->json('data.output');
    };

    $this->save = fn (array $input = []): array => ($this->write)('save-article', ['title' => 'Ferry guide', 'html' => ARTICLE, ...$input]);

    $this->category = function (string $name): string {
        $this->publish("A page about {$name}", options: ['category' => $name]);

        return (string) Term::query()->where('taxonomy', 'category')->where('name', $name)->value('id');
    };

    $this->image = fn (): string => $this->post('/api/manage/v1/media', ['file' => UploadedFile::fake()->image('ferry.png', 60, 40)], $this->headers)->assertCreated()->json('data.id');

    $this->working = fn (string $id): ContentRevision => ContentRevision::query()->findOrFail(Content::query()->findOrFail($id)->working_revision_id);
});

it('says it is connected', function (): void {
    expect(($this->read)('status'))->toHaveKeys(['version', 'site', 'language'])
        ->and(($this->read)('status')['version'])->toBe(json_decode((string) file_get_contents(dirname(__DIR__, 2).'/teme-plugin.json'), true)['version']);
});

it('adds an article with its blocks, address, category, author, image, description and keyword', function (): void {
    $travel = ($this->category)('Travel');
    $author = User::factory()->create()->assignRole('author');
    $image = ($this->image)();

    $saved = ($this->save)([
        'slug' => 'ferry-times',
        'description' => 'When the ferries leave.',
        'focus_keyword' => 'ferry times',
        'categories' => ['travel'],
        'author' => (string) $author->id,
        'featured_media' => $image,
    ]);

    expect($saved)->toMatchArray(['created' => true, 'status' => 'draft', 'waiting' => false, 'notes' => []])
        ->and($saved['edit_url'])->toEndWith('/admin/content/'.$saved['id'].'/edit');

    $item = Content::query()->findOrFail($saved['id']);
    $revision = ($this->working)($saved['id']);
    $types = array_column($revision->document['content'], 'type');
    $all = json_encode([$revision->fields, $revision->document]);

    expect($item->slug)->toBe('ferry-times')
        ->and($revision->title)->toBe('Ferry guide')
        ->and($types)->toBe(['heading', 'paragraph', 'bulletList', 'table'])
        ->and($revision->terms)->toBe([$travel])
        ->and($all)->toContain('When the ferries leave.')
        ->and($all)->toContain('"focus_keyword":"ferry times"')
        ->and($all)->toContain($image)
        ->and($all)->toContain('example.com');
});

it('publishes an article, and updates the same one without taking it off the site', function (): void {
    $first = ($this->save)(['slug' => 'ferry-guide', 'status' => 'published', 'tags' => ['Boats']]);

    expect($first)->toMatchArray(['created' => true, 'status' => 'published', 'waiting' => false])
        ->and($first['url'])->toContain('ferry-guide');

    $again = ($this->save)(['id' => $first['id'], 'title' => 'Ferry guide, corrected']);

    expect($again)->toMatchArray(['id' => $first['id'], 'created' => false, 'status' => 'published', 'waiting' => true])
        ->and(Content::query()->where('type', 'post')->count())->toBe(1)
        ->and(($this->working)($first['id'])->title)->toBe('Ferry guide, corrected')
        ->and($this->fetch(parse_url($first['url'], PHP_URL_PATH))->assertOk()->getContent())->not->toContain('corrected');

    $live = ($this->save)(['id' => $first['id'], 'title' => 'Ferry guide, corrected', 'status' => 'published']);

    expect($live)->toMatchArray(['id' => $first['id'], 'status' => 'published', 'waiting' => false]);
});

it('leaves what an update does not name as it was', function (): void {
    ($this->category)('Travel');
    ($this->category)('Sea');
    $image = ($this->image)();
    $first = ($this->save)(['slug' => 'kept', 'categories' => ['travel'], 'tags' => ['Boats'], 'description' => 'Kept words.', 'focus_keyword' => 'kept phrase', 'featured_media' => $image]);
    $before = ($this->working)($first['id']);

    ($this->save)(['id' => $first['id'], 'title' => 'New title']);
    $after = ($this->working)($first['id']);

    expect($after->title)->toBe('New title')
        ->and($after->terms)->toEqualCanonicalizing($before->terms)
        ->and($after->fields)->toEqual($before->fields)
        ->and(Content::query()->find($first['id'])->slug)->toBe('kept');

    // Until temecms/teme#1305, an update leaves the terms alone rather than lose the tags.
    $again = ($this->save)(['id' => $first['id'], 'categories' => ['sea']]);

    expect($again['notes'])->toHaveCount(1)
        ->and(($this->working)($first['id'])->terms)->toEqualCanonicalizing($before->terms);
});

it('keeps an article whose address is taken, and says so', function (): void {
    ($this->save)(['slug' => 'ferry-times']);
    $second = ($this->save)(['title' => 'Another guide', 'slug' => 'ferry-times']);

    expect($second['notes'])->toHaveCount(1)
        ->and($second['notes'][0])->toContain('ferry-times')
        ->and(Content::query()->find($second['id'])->slug)->toBe('another-guide');
});

it('puts a new article in review when asked', function (): void {
    expect(($this->save)(['status' => 'review'])['status'])->toBe('review');
});

it('says whether an article sent before is still there', function (): void {
    $saved = ($this->save)();

    expect(($this->read)('find-article', ['id' => $saved['id']]))->toMatchArray(['found' => true, 'status' => 'draft'])
        ->and(($this->read)('find-article', ['id' => '01k5z0f1ed00000000000000zz']))->toBe(['found' => false]);
});

it('does not update an article in the trash', function (): void {
    $saved = ($this->save)();
    $this->trash(new ItemRef($saved['id'], 'post', 'Ferry guide', 'draft', null, 'en'));

    expect(($this->read)('find-article', ['id' => $saved['id']])['found'])->toBeFalse();
});

it('refuses a language the site does not have, and writes nothing', function (): void {
    $input = ['title' => 'Guide', 'html' => '<p>Hola</p>', 'language' => 'pt-BR'];
    $token = ($this->tool)('save-article', 'preview', ['input' => $input])->assertOk()->json('data.token');

    ($this->tool)('save-article', 'run', ['input' => $input, 'token' => $token])->assertStatus(422)->assertJsonPath('code', 'tool_refused');
    expect(Content::query()->where('type', 'post')->count())->toBe(0);
});

it('does no more than the key’s person may', function (): void {
    $contributor = User::factory()->create()->assignRole('contributor');
    $headers = ManageApiFixture::headers(ManageApiFixture::key($contributor, ['tools.run'], name: 'Contributor'));
    $input = ['title' => 'Guide', 'html' => '<p>Hi</p>', 'status' => 'published'];
    $token = ($this->tool)('save-article', 'preview', ['input' => $input], $headers)->assertOk()->json('data.token');

    ($this->tool)('save-article', 'run', ['input' => $input, 'token' => $token], $headers)->assertStatus(422);
    expect(Content::query()->where('type', 'post')->count())->toBe(0);
});

it('is safe in a long-lived worker', function (): void {
    $this->assertWorkerSafe(['/']);
});
