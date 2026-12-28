<?php

use App\Enums\StationSiteType;
use App\Models\AboutCard;
use App\Models\Event;
use App\Models\Post;
use App\Models\Station;

beforeEach(function () {
    $this->bandung = Station::factory()->create(['slug' => 'oz-bandung', 'rewards_page_enabled' => false]);
    $this->bali = Station::factory()->create(['slug' => 'oz-bali', 'site_type' => StationSiteType::Basic]);
});

it('lists every public page and leaves out what visitors cannot open', function () {
    Station::factory()->inactive()->create(['slug' => 'oz-closed']);
    Post::factory()->published()->for($this->bandung)->create(['slug' => 'live-story']);
    Post::factory()->for($this->bandung)->create(['slug' => 'draft-story']);
    Post::factory()->scheduled()->for($this->bandung)->create(['slug' => 'tomorrow-story']);
    Event::factory()->for($this->bandung)->create(['slug' => 'beach-gig']);
    AboutCard::factory()->for($this->bandung)->create(['slug' => 'sejarah']);
    AboutCard::factory()->for($this->bandung)->inactive()->create(['slug' => 'draft-card']);

    $xml = $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->getContent();

    $paths = [];
    foreach (simplexml_load_string($xml)->url as $url) {
        $paths[] = parse_url((string) $url->loc, PHP_URL_PATH) ?? '/';
    }

    expect($paths)->toContain('/', '/oz-bandung', '/oz-bandung/programs', '/oz-bandung/chart',
        '/oz-bandung/news/live-story', '/oz-bandung/events/beach-gig', '/oz-bandung/about/sejarah',
        '/oz-bali', '/oz-bali/privacy')
        ->not->toContain('/oz-bandung/news/draft-story', '/oz-bandung/news/tomorrow-story',
            '/oz-bandung/rewards', '/oz-bandung/about/draft-card', '/oz-bali/programs', '/oz-closed');

    // Every listed page really opens.
    foreach ($paths as $path) {
        $this->get($path)->assertOk();
    }
});

it('points crawlers at the sitemap on the main site only', function () {
    config(['oz.domains.main' => 'ozmedianet.test', 'oz.domains.admin' => 'admin.ozmedianet.test']);

    $this->get('http://ozmedianet.test/robots.txt')
        ->assertOk()
        ->assertSee('Sitemap: http://ozmedianet.test/sitemap.xml', escape: false);

    $this->get('http://admin.ozmedianet.test/robots.txt')
        ->assertOk()
        ->assertSee('Disallow: /', escape: false)
        ->assertDontSee('Sitemap');
});

it('gives pages without their own picture the station share card', function (string $path, string $image) {
    $this->get($path)->assertSee('<meta property="og:image" content="'.url($image).'">', escape: false);
})->with([
    'station home' => ['/oz-bandung', '/images/share/oz-bandung.png'],
    'station page' => ['/oz-bandung/programs', '/images/share/oz-bandung.png'],
    'basic station' => ['/oz-bali', '/images/share/oz-bali.png'],
    'main site' => ['/', '/images/share/oz-media.png'],
]);

it('falls back to OZ Media for a station without its own card', function () {
    Station::factory()->create(['slug' => 'oz-jakarta']);

    $this->get('/oz-jakarta')->assertSee('content="'.url('/images/share/oz-media.png').'"', escape: false);
});
