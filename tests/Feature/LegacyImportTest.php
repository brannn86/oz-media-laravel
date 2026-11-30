<?php

use App\Enums\PostCategory;
use App\Enums\PostStatus;
use App\Models\Event;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\OzBandungSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;

it('imports firebase listeners once and leaves existing accounts alone', function () {
    $existing = User::factory()->create(['email' => 'old@example.com', 'name' => 'Already Here']);
    $file = 'storage/framework/testing/firebase-users.json';
    @mkdir(base_path(dirname($file)), recursive: true);
    file_put_contents(base_path($file), json_encode([
        ['uid' => 'a', 'email' => 'New@Example.com', 'name' => 'Dewi', 'photoUrl' => 'https://lh3.googleusercontent.com/'.str_repeat('x', 1100), 'disabled' => false, 'googleId' => '111', 'createdAt' => 'Mon, 02 Nov 2026 10:00:00 GMT'],
        ['uid' => 'b', 'email' => 'old@example.com', 'name' => 'Someone Else', 'disabled' => false, 'googleId' => '222', 'createdAt' => 'Mon, 02 Nov 2026 10:00:00 GMT'],
        ['uid' => 'c', 'email' => 'gone@example.com', 'name' => 'Disabled', 'disabled' => true, 'googleId' => '333', 'createdAt' => 'Mon, 02 Nov 2026 10:00:00 GMT'],
    ]));

    $this->artisan('oz:import-firebase-users', ['file' => $file])->assertSuccessful();
    $this->artisan('oz:import-firebase-users', ['file' => $file])->assertSuccessful();

    $dewi = User::where('google_id', '111')->sole();
    expect($dewi->email)->toBe('new@example.com')
        ->and($dewi->email_verified_at)->not->toBeNull()
        ->and($dewi->created_at->format('Y-m-d H:i'))->toBe('2026-11-02 17:00')
        ->and($existing->fresh()->name)->toBe('Already Here')
        ->and($existing->fresh()->google_id)->toBeNull()
        ->and(User::count())->toBe(2);

    unlink(base_path($file));
});

it('imports published cms news once, keeping slugs and mapping health to science', function () {
    $this->seed([RolesAndPermissionsSeeder::class, OzBandungSeeder::class]);
    $author = User::factory()->create(['name' => 'Jeday']);

    Http::fake(['cms.test/api/news*' => Http::response(['hasNextPage' => false, 'docs' => [[
        'title' => 'Sehat Itu Mahal', 'slug' => 'sehat-itu-mahal', 'category' => 'health', 'authorName' => 'Jeday',
        'summary' => 'Ringkas.', 'bodyHtml' => '<p>Isi.</p>', 'sourceName' => 'ANTARA', 'sourceUrl' => 'https://antaranews.com',
        'publishedAt' => '2026-11-01T03:00:00.000Z', 'createdAt' => '2026-11-01T02:00:00.000Z', 'updatedAt' => '2026-11-01T02:00:00.000Z',
    ]]])]);

    $this->artisan('oz:import-cms-news', ['--cms' => 'https://cms.test'])->assertSuccessful();
    $this->artisan('oz:import-cms-news', ['--cms' => 'https://cms.test'])->assertSuccessful();

    $post = Post::where('slug', 'sehat-itu-mahal')->sole();
    expect($post->category)->toBe(PostCategory::Science)
        ->and($post->author_id)->toBe($author->id)
        ->and($post->isPublished())->toBeTrue()
        ->and($post->published_at->format('Y-m-d H:i'))->toBe('2026-11-01 10:00')
        ->and($post->wasUpdatedAfterPublishing())->toBeFalse()
        ->and($post->body)->toBe('<p>Isi.</p>');
});

it('imports cms drafts from a file as unpublished posts without a publish date', function () {
    $this->seed([RolesAndPermissionsSeeder::class, OzBandungSeeder::class]);
    $file = 'storage/framework/testing/cms-drafts.json';
    @mkdir(base_path(dirname($file)), recursive: true);
    file_put_contents(base_path($file), json_encode([[
        '_status' => 'draft', 'title' => 'Belum Terbit', 'slug' => 'belum-terbit', 'category' => 'sports', 'summary' => 'Nanti.',
        'bodyHtml' => '<p>Draf.</p>', 'publishedAt' => '2026-07-01T01:00:00+00:00', 'createdAt' => '2026-06-30T01:00:00+00:00', 'updatedAt' => '2026-06-30T01:00:00+00:00',
    ]]));

    $this->artisan('oz:import-cms-news', ['--file' => $file])->assertSuccessful();

    $post = Post::where('slug', 'belum-terbit')->sole();
    expect($post->status)->toBe(PostStatus::Draft)
        ->and($post->published_at)->toBeNull()
        ->and($post->body)->toBe('<p>Draf.</p>');

    unlink(base_path($file));
});

it('imports cms activities as events with the cover as poster', function () {
    $this->seed([RolesAndPermissionsSeeder::class, OzBandungSeeder::class]);

    Http::fake(['cms.test/api/activities*' => Http::response(['docs' => [[
        'title' => 'Forestra 2026', 'slug' => 'forestra-2026', 'organizer' => 'OZ Radio Bandung', 'venue' => 'Orchid Forest Cikole',
        'summary' => 'Kembali & lebih besar.', 'bodyHtml' => '<p>Isi.</p>', 'startDate' => '2026-08-28T17:00:00.000Z', 'endDate' => null,
        'createdAt' => '2026-08-01T02:00:00.000Z', 'updatedAt' => '2026-08-01T02:00:00.000Z',
        'gallery' => [['url' => 'http://127.0.0.1:1/unreachable.jpg']],
    ]]])]);

    // The photo can't be fetched: reported, and the event still comes in.
    $this->artisan('oz:import-cms-activities', ['--cms' => 'https://cms.test'])
        ->expectsOutputToContain('gallery photo not copied')
        ->assertSuccessful();
    $this->artisan('oz:import-cms-activities', ['--cms' => 'https://cms.test'])->assertSuccessful();

    $event = Event::where('slug', 'forestra-2026')->sole();
    expect($event->is_oz_event)->toBeTrue()
        ->and($event->location)->toBe('Orchid Forest Cikole')
        ->and($event->start_date->format('Y-m-d H:i'))->toBe('2026-08-29 00:00')
        ->and($event->end_date)->toBeNull()
        ->and($event->description)->toBe('<p>Kembali &amp; lebih besar.</p><p>Isi.</p>');
});
