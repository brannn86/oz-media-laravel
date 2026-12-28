<?php

use App\Actions\NowPlaying\GetWeeklyChartAction;
use App\Models\Station;
use App\Models\TrackPlay;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // A Wednesday: the chart covers Monday 7 to Sunday 13 December.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00', 'Asia/Jakarta'));
    $this->station = Station::factory()->create(['slug' => 'oz-bandung']);
});

function played(string $title, string $at, array $attributes = []): TrackPlay
{
    return TrackPlay::factory()->for(test()->station)->create([
        'title' => $title,
        'artist' => 'RAN',
        'listeners' => 10,
        'started_at' => CarbonImmutable::parse($at, 'Asia/Jakarta')->setTimezone(config('app.timezone')),
        ...$attributes,
    ]);
}

function chart(): array
{
    return app(GetWeeklyChartAction::class)->handle(test()->station);
}

it('ranks last week by plays, then listeners, then the latest play', function () {
    foreach (['2026-12-07 08:00', '2026-12-08 08:00', '2026-12-09 08:00'] as $at) {
        played('Most', $at);
    }
    // In between, so the plays above aren't one song reported twice.
    played('Filler', '2026-12-08 12:00', ['listeners' => 1]);
    played('Early', '2026-12-10 08:00');
    played('Late', '2026-12-10 09:00');
    played('Loved', '2026-12-07 09:00', ['listeners' => 50]);
    TrackPlay::factory()->create(['title' => 'Elsewhere', 'started_at' => now()->subDays(5)]);

    expect(array_column(chart()['entries'], 'title'))->toBe(['Most', 'Loved', 'Late', 'Early', 'Filler'])
        ->and(chart()['entries'][0])->toMatchArray(['position' => 1, 'plays' => 3, 'weeks' => 1, 'previous' => null]);
});

it('counts Monday to Sunday in WIB', function () {
    played('Sunday before', '2026-12-06 23:59');
    played('First', '2026-12-07 00:00');
    played('Last', '2026-12-13 23:59');
    played('This week', '2026-12-14 00:00');

    $chart = chart();

    expect(array_column($chart['entries'], 'title'))->toEqualCanonicalizing(['First', 'Last'])
        ->and($chart['from'])->toBe('2026-12-07T00:00:00+07:00')
        ->and($chart['to'])->toBe('2026-12-13T23:59:59+07:00');
});

it('counts a song once when it is reported twice in a row, however it is typed', function () {
    played('Dekat Di Hati', '2026-12-07 08:00', ['artwork_url' => 'https://cdn.example.com/a.jpg']);
    played('DEKAT DI HATI', '2026-12-07 08:03');
    played('Other', '2026-12-07 08:06');
    played('Dekat di Hati (Radio Edit)', '2026-12-08 08:00');

    expect(chart()['entries'][0])->toMatchArray(['plays' => 2, 'artwork_url' => 'https://cdn.example.com/a.jpg']);
});

it('keeps songs in other scripts apart and leaves out station IDs', function () {
    played('사랑', '2026-12-07 08:00');
    played('바람', '2026-12-07 08:05');
    played('OZ Station ID', '2026-12-07 08:10', ['artist' => null]);

    expect(chart()['entries'])->toHaveCount(2);
});

it('shows where a song stood the week before', function () {
    played('Climber', '2026-11-30 08:00', ['listeners' => 1]);
    played('Faller', '2026-11-30 09:00', ['listeners' => 2]);
    played('Returning', '2026-11-24 08:00');

    played('Climber', '2026-12-07 08:00', ['listeners' => 9]);
    played('Faller', '2026-12-07 09:00', ['listeners' => 8]);
    played('Returning', '2026-12-07 10:00', ['listeners' => 7]);

    $rows = array_map(fn (array $entry): array => [$entry['title'], $entry['previous'], $entry['weeks']], chart()['entries']);

    expect($rows)->toBe([['Climber', 2, 2], ['Faller', 1, 2], ['Returning', null, 2]]);
});

it('stops at ten songs', function () {
    foreach (range(1, 12) as $i) {
        played("Song {$i}", "2026-12-08 08:{$i}");
    }

    expect(chart()['entries'])->toHaveCount(10);
});

it('shows the chart on its page and the station home, renewed on Monday', function () {
    played('Last week', '2026-12-10 08:00');
    played('This week', '2026-12-15 08:00');

    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page->where('chart.entries.0.title', 'Last week'));
    $this->get('/oz-bandung/chart')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('station/chart')
        ->where('chart.entries.0.title', 'Last week'));

    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:00', 'Asia/Jakarta'));

    $this->get('/oz-bandung/chart')->assertInertia(fn (Assert $page) => $page
        ->has('chart.entries', 1)
        ->where('chart.entries.0.title', 'This week'));
});
