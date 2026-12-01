<?php

use App\Enums\SocialPlatform;
use App\Enums\VideoOrientation;
use App\Models\SocialHighlight;
use App\Models\Station;
use Database\Seeders\OzBandungSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('detects which way a social video is shot from its platform and link', function (SocialPlatform $platform, string $url, VideoOrientation $expected) {
    expect(SocialHighlight::detectOrientation($platform, $url))->toBe($expected);
})->with([
    'YouTube video' => [SocialPlatform::YouTube, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', VideoOrientation::Landscape],
    'youtu.be link' => [SocialPlatform::YouTube, 'https://youtu.be/dQw4w9WgXcQ', VideoOrientation::Landscape],
    'YouTube Short' => [SocialPlatform::YouTube, 'https://www.youtube.com/shorts/dQw4w9WgXcQ', VideoOrientation::Portrait],
    'TikTok' => [SocialPlatform::TikTok, 'https://www.tiktok.com/@ozradiobandung/video/7300000000000000000', VideoOrientation::Portrait],
    'Instagram' => [SocialPlatform::Instagram, 'https://www.instagram.com/reel/Cabc123/', VideoOrientation::Portrait],
]);

it('lets the admin override the detected format', function () {
    $this->seed([RolesAndPermissionsSeeder::class, OzBandungSeeder::class]);
    $station = Station::where('slug', 'oz-bandung')->first();
    $station->socialHighlights()->delete();

    SocialHighlight::factory()->for($station)->featured()->create([
        'platform' => SocialPlatform::YouTube,
        'post_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'orientation' => VideoOrientation::Portrait,
        'sort_order' => 1,
    ]);
    SocialHighlight::factory()->for($station)->featured()->create([
        'platform' => SocialPlatform::YouTube,
        'post_url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa',
        'orientation' => null,
        'sort_order' => 2,
    ]);

    // The overridden one counts as short-form; the auto one is a long video.
    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page
        ->has('highlights', 1)
        ->where('highlights.0.orientation', 'portrait')
        ->has('videos', 1)
        ->where('videos.0.orientation', 'landscape'));
});

it('gives long YouTube videos their own section and keeps the socials row short-form', function () {
    $this->seed([RolesAndPermissionsSeeder::class, OzBandungSeeder::class]);
    $station = Station::where('slug', 'oz-bandung')->first();
    $station->socialHighlights()->delete();

    foreach (range(1, 5) as $n) {
        SocialHighlight::factory()->for($station)->featured()->create([
            'platform' => SocialPlatform::YouTube,
            'post_url' => "https://www.youtube.com/watch?v=video{$n}abcd",
            'orientation' => null,
            'sort_order' => $n,
        ]);
    }
    SocialHighlight::factory()->for($station)->featured()->create([
        'platform' => SocialPlatform::TikTok,
        'post_url' => 'https://www.tiktok.com/@ozradiobandung/video/7300000000000000000',
        'orientation' => null,
        'sort_order' => 6,
    ]);
    // Not featured: on neither.
    SocialHighlight::factory()->for($station)->create([
        'platform' => SocialPlatform::YouTube,
        'post_url' => 'https://www.youtube.com/watch?v=hiddenabcde',
        'is_featured' => false,
    ]);

    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page
        ->has('videos', 4)
        ->where('videos.0.embed_url', 'https://www.youtube.com/embed/video1abcd?rel=0')
        ->has('highlights', 1)
        ->where('highlights.0.platform', 'tiktok')
        ->where('highlights.0.embed_url', null));
});
