<?php

use App\Actions\NowPlaying\GetNowPlayingAction;
use App\Actions\NowPlaying\SyncNowPlayingAction;
use App\Enums\SongRequestStatus;
use App\Events\ListenerCountUpdated;
use App\Events\Live\SongRequestUpdated;
use App\Events\NowPlayingUpdated;
use App\Http\Resources\NowPlayingResource;
use App\Models\SongRequest;
use App\Models\Station;
use App\Models\TrackPlay;
use App\Support\Icecast\ListenerCount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const STATUS_URL = 'https://streaming.example.com:8443/status-json.xsl';

beforeEach(function () {
    Http::preventStrayRequests();
    // Later Http::fake() calls don't replace a stub, so one stub serves whatever the test set last.
    $this->icecast = Http::response('not set', 500);
    $this->itunes = [];
    $this->deezer = [];
    Http::fake([
        STATUS_URL => fn () => test()->icecast,
        'itunes.apple.com/*' => fn () => test()->itunes === null ? Http::response('', 503) : Http::response(['results' => test()->itunes]),
        'api.deezer.com/*' => fn () => Http::response(['data' => test()->deezer]),
    ]);
    Event::fake([NowPlayingUpdated::class, SongRequestUpdated::class, ListenerCountUpdated::class]);

    $this->station = Station::factory()->create([
        'slug' => 'oz-bandung',
        'stream_audio_url' => 'https://streaming.example.com:8443/ozbandung',
    ]);
});

/**
 * Icecast's status-json.xsl: one mount is an object, several a list.
 *
 * @param  array<int, array<string, mixed>>  $sources
 */
function icecastReturns(array $sources): void
{
    test()->icecast = Http::response(['icestats' => [
        'server_id' => 'Icecast 2.4.4',
        ...($sources === [] ? [] : ['source' => count($sources) === 1 ? $sources[0] : $sources]),
    ]]);
}

function mount(?string $title, string $path = '/ozbandung', int $listeners = 14): array
{
    return [
        'listenurl' => "http://streaming.example.com:8000{$path}",
        'listeners' => $listeners,
        'bitrate' => 96,
        'title' => $title,
    ];
}

function sync(): ?TrackPlay
{
    return app(SyncNowPlayingAction::class)->handle(test()->station);
}

it('derives the Icecast status URL from the audio stream URL', function (?string $audio, ?array $expected) {
    $station = Station::factory()->make(['stream_audio_url' => $audio]);

    expect($station->icecastStatusEndpoint())->toBe($expected);
})->with([
    'icecast mount' => ['https://streaming.ozradio.id:8443/ozbandung', ['url' => 'https://streaming.ozradio.id:8443/status-json.xsl', 'mount' => '/ozbandung']],
    'no port' => ['http://radio.example.com/live.mp3', ['url' => 'http://radio.example.com/status-json.xsl', 'mount' => '/live.mp3']],
    'hls' => ['https://cdn.example.com/live/index.m3u8', null],
    'no path' => ['https://radio.example.com/', null],
    'empty' => [null, null],
]);

it('records the song on air, parsed as Title - Artist, and broadcasts it', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);

    $play = sync();

    expect($play)
        ->title->toBe('Hatchu!!')
        ->artist->toBe('Salma Salsabil')
        ->raw_title->toBe('Hatchu!! - Salma Salsabil')
        ->listeners->toBe(14)
        ->ended_at->toBeNull();

    Event::assertDispatched(NowPlayingUpdated::class, fn (NowPlayingUpdated $event) => $event->track?->is($play)
        && $event->broadcastAs() === 'now-playing.updated'
        && $event->broadcastOn()[0]->name === 'station.oz-bandung'
        && $event->broadcastWith()['track']['title'] === 'Hatchu!!');
});

it('honours the Artist - Title format and titles without an artist', function () {
    $this->station->update(['stream_title_format' => 'artist_title']);
    icecastReturns([mount('Salma Salsabil - Hatchu!!')]);

    expect(sync())->title->toBe('Hatchu!!')->artist->toBe('Salma Salsabil');

    icecastReturns([mount('OZ Radio Station ID')]);

    expect(sync())->title->toBe('OZ Radio Station ID')->artist->toBeNull();
});

it('does nothing while the same song is still playing', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);
    $first = sync();

    $again = sync();

    expect($again->is($first))->toBeTrue()
        ->and(TrackPlay::count())->toBe(1);
    Event::assertDispatchedTimes(NowPlayingUpdated::class, 1);
});

it('closes the previous song when the title changes', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);
    $first = sync();

    $this->travel(3)->minutes();
    icecastReturns([mount('Komang - Raim Laode')]);
    $second = sync();

    expect($first->fresh()->ended_at)->not->toBeNull()
        ->and($second->title)->toBe('Komang')
        ->and($this->station->trackPlays()->onAir()->count())->toBe(1);
});

it('picks the station mount when the server carries several', function () {
    icecastReturns([mount('Other - Station', '/ozbali'), mount('Komang - Raim Laode')]);

    expect(sync()->title)->toBe('Komang');
});

it('ends the open song when the mount goes offline or loses its title', function (array $sources) {
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);
    $play = sync();

    icecastReturns($sources);

    expect(sync())->toBeNull()
        ->and($play->fresh()->ended_at)->not->toBeNull();
    Event::assertDispatched(NowPlayingUpdated::class, fn (NowPlayingUpdated $event) => $event->track === null);
})->with([
    'no mounts' => [[]],
    'other mount only' => [[mount('Other - Station', '/ozbali')]],
    'empty title' => [[mount('')]],
]);

it('keeps the song through a short Icecast outage and ends it after the grace period', function () {
    Log::spy();
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);
    $play = sync();

    $this->icecast = Http::response('Bad gateway', 502);

    expect(sync()?->is($play))->toBeTrue();
    expect(sync()?->is($play))->toBeTrue();
    Log::shouldHaveReceived('warning')->once();

    $this->travel(SyncNowPlayingAction::OUTAGE_GRACE_SECONDS + 1)->seconds();

    expect(sync())->toBeNull()
        ->and($play->fresh()->ended_at)->not->toBeNull();
});

it('marks open requests for the song as played', function () {
    $approved = SongRequest::factory()->approved()->for($this->station)->create(['song_title' => 'hatchu', 'artist' => 'Salma Salsabil']);
    $pending = SongRequest::factory()->for($this->station)->create(['song_title' => 'Hatchu!!', 'artist' => 'salma salsabil']);
    $otherSong = SongRequest::factory()->for($this->station)->create(['song_title' => 'Komang', 'artist' => 'Raim Laode']);
    $otherStation = SongRequest::factory()->create(['song_title' => 'Hatchu!!', 'artist' => 'Salma Salsabil']);

    icecastReturns([mount('Hatchu!! (Radio Edit) - Salma Salsabil feat. Someone')]);
    sync();

    expect($approved->fresh()->status)->toBe(SongRequestStatus::Played)
        ->and($pending->fresh()->status)->toBe(SongRequestStatus::Played)
        ->and($otherSong->fresh()->status)->toBe(SongRequestStatus::Pending)
        ->and($otherStation->fresh()->status)->toBe(SongRequestStatus::Pending);
    Event::assertDispatchedTimes(SongRequestUpdated::class, 2);
});

it('does not match a different artist with the same song title', function () {
    $request = SongRequest::factory()->for($this->station)->create(['song_title' => 'Hatchu!!', 'artist' => 'Somebody Else']);

    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);
    sync();

    expect($request->fresh()->status)->toBe(SongRequestStatus::Pending);
});

it('syncs every active station from the scheduled command', function () {
    Station::factory()->inactive()->create(['stream_audio_url' => 'https://elsewhere.example.com/x']);
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);

    $this->artisan('stations:sync-now-playing')
        ->expectsOutputToContain('oz-bandung: Hatchu!! / Salma Salsabil')
        ->assertSuccessful();

    expect(Http::recorded(fn ($request) => $request->url() === STATUS_URL))->toHaveCount(1);
});

it('keeps the Icecast listener count and pushes it only when it changes', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 14)]);
    sync();
    sync();

    expect(ListenerCount::get($this->station))->toBe(14);
    Event::assertDispatchedTimes(ListenerCountUpdated::class, 1);

    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 16)]);
    sync();

    expect(ListenerCount::get($this->station))->toBe(16);
    Event::assertDispatched(ListenerCountUpdated::class, fn (ListenerCountUpdated $event): bool => $event->broadcastWith() === ['listeners' => 16]
        && $event->broadcastAs() === 'listeners.updated');
});

it('forgets the listener count when the mount goes offline or Icecast stays down', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 14)]);
    sync();

    icecastReturns([]);
    sync();
    expect(ListenerCount::get($this->station))->toBeNull();

    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 9)]);
    sync();
    test()->icecast = Http::response('down', 503);
    sync();
    expect(ListenerCount::get($this->station))->toBe(9);

    $this->travel(SyncNowPlayingAction::OUTAGE_GRACE_SECONDS + 1)->seconds();
    sync();
    expect(ListenerCount::get($this->station))->toBeNull();
});

it('includes the listener count in the now-playing payload', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 21)]);
    sync();

    $payload = NowPlayingResource::make(app(GetNowPlayingAction::class)->handle($this->station))->resolve();

    expect($payload['listeners'])->toBe(21)
        ->and($payload['track']['title'])->toBe('Hatchu!!');
});

it('keeps the Icecast peak and when the stream started', function () {
    icecastReturns([[...mount('Hatchu!! - Salma Salsabil', listeners: 16), 'listener_peak' => 22, 'stream_start_iso8601' => '2026-11-24T13:50:46+0800']]);
    sync();

    expect(ListenerCount::stats($this->station))->toBe([
        'listeners' => 16,
        'peak' => 22,
        'since' => '2026-11-24T13:50:46+08:00',
    ]);
});

it('samples the Icecast count once every quarter hour', function () {
    $this->travelTo(Carbon::parse('2026-11-24 10:01:00'));
    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 14)]);
    sync();
    sync();

    $this->travelTo(Carbon::parse('2026-11-24 10:16:00'));
    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 20)]);
    sync();

    expect(DB::table('icecast_samples')->orderBy('sampled_at')->pluck('listeners')->all())->toBe([14, 20])
        ->and(Carbon::parse(DB::table('icecast_samples')->min('sampled_at'))->format('H:i'))->toBe('10:00');
});

it('groups Icecast listeners by player when the admin login is set', function () {
    config(['oz.now_playing.icecast_admin_password' => 'secret']);
    $this->travelTo(Carbon::parse('2026-11-24 10:01:00'));
    Http::fake(['https://streaming.example.com:8443/admin/listclients*' => Http::response(<<<'XML'
        <?xml version="1.0"?>
        <icestats><source mount="/ozbandung"><Listeners>3</Listeners>
          <listener id="1"><IP>203.0.113.9</IP><UserAgent>AlexaMediaPlayer/2.1</UserAgent><Connected>60</Connected></listener>
          <listener id="2"><IP>203.0.113.10</IP><UserAgent>Mozilla/5.0 (Windows NT 10.0) Chrome/131.0</UserAgent><Connected>90</Connected></listener>
          <listener id="3"><IP>203.0.113.11</IP><UserAgent>Sonos/80.1</UserAgent><Connected>30</Connected></listener>
        </source></icestats>
        XML)]);
    icecastReturns([mount('Hatchu!! - Salma Salsabil', listeners: 3)]);

    sync();

    expect(DB::table('icecast_client_samples')->orderBy('category')->pluck('listeners', 'category')->all())
        ->toBe(['Smart speakers & TVs' => 2, 'Web browsers' => 1]);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/admin/listclients?mount=%2Fozbandung')
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('admin:secret')));
});

it('skips the listener list without an admin login', function () {
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);

    sync();

    expect(DB::table('icecast_client_samples')->count())->toBe(0);
});

function itunesSong(string $title, string $artist, string $id = 'a'): array
{
    return ['trackName' => $title, 'artistName' => $artist, 'artworkUrl100' => "https://is1-ssl.mzstatic.com/{$id}/100x100bb.jpg"];
}

it('stores the album cover and sends it with the song', function () {
    $this->itunes = [itunesSong('Hatchu!!', 'Someone Else', 'wrong'), itunesSong('Hatchu!!', 'Salma Salsabil')];
    icecastReturns([mount('Hatchu!! - Salma Salsabil')]);

    expect(sync()->artwork_url)->toBe('https://is1-ssl.mzstatic.com/a/600x600bb.jpg');
    Event::assertDispatched(NowPlayingUpdated::class, fn (NowPlayingUpdated $event) => $event->broadcastWith()['track']['artwork_url'] === 'https://is1-ssl.mzstatic.com/a/600x600bb.jpg');
});

it('only takes a cover when title and artist match', function (string $streamTitle, string $title, string $artist, bool $matches) {
    $this->itunes = [itunesSong($title, $artist)];
    icecastReturns([mount($streamTitle)]);

    expect(sync()->artwork_url !== null)->toBe($matches);
})->with([
    'spelling' => ['NOTHING LAST FOREVER - RAN', 'Nothing Lasts Forever', 'RAN', true],
    'jr' => ['KAMU - COBOY JR', 'Kamu', 'Coboy Junior', true],
    'feat and brackets' => ['SEKALI LAGI ( Ost. Film LUX ) - IPANG ( BIP ) feat Someone', 'Sekali Lagi', 'Ipang', true],
    'several artists' => ['Semenjak Ada Dirimu - Yovie Widianto, HIVI!', 'Semenjak Ada Dirimu', 'HIVI! & Yovie Widianto', true],
    'other artist' => ['Nothing Last Forever - RAN', 'Nothing Lasts Forever', 'Maroon 5', false],
    'other song' => ['Kamu - RAN', 'Kami', 'RAN', false],
    'other part' => ['Cerita Cinta Kita Part 1 - RAN', 'Cerita Cinta Kita Part 2', 'RAN', false],
    'karaoke' => ['Yellow - Coldplay', 'Yellow (Karaoke Version)', 'Coldplay', false],
    'no artist' => ['OZ Radio Station ID', 'OZ Radio Station ID', 'OZ', false],
]);

it('falls back to Deezer when iTunes is down', function () {
    $this->itunes = null;
    $this->deezer = [['title' => 'Komang', 'artist' => ['name' => 'Raim Laode'], 'album' => ['cover_big' => 'https://cdn.example.com/komang.jpg']]];
    icecastReturns([mount('Komang - Raim Laode')]);

    expect(sync()->artwork_url)->toBe('https://cdn.example.com/komang.jpg');
});

it('reuses the cover from an earlier play', function () {
    TrackPlay::factory()->ended()->create(['raw_title' => 'Komang - Raim Laode', 'artwork_url' => 'https://cdn.example.com/earlier.jpg']);
    icecastReturns([mount('Komang - Raim Laode')]);

    expect(sync()->artwork_url)->toBe('https://cdn.example.com/earlier.jpg');
    Http::assertSentCount(1);
});
