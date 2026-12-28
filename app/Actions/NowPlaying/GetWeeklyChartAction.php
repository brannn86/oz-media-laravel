<?php

namespace App\Actions\NowPlaying;

use App\Actions\Broadcast\GetCurrentBroadcastAction;
use App\Models\Station;
use App\Models\TrackPlay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The ten songs a station played most in the last full week (Monday to
 * Sunday, WIB), with where each stood the week before. Equal plays are
 * settled by average listeners, then by the most recent play.
 */
class GetWeeklyChartAction
{
    private const SIZE = 10;

    /** shortcut: "weeks on the chart" counts at most this many weeks, store the charts if songs stay longer. */
    private const LOOKBACK_WEEKS = 12;

    /** The Monday the current chart came out. */
    public static function publishedAt(): CarbonImmutable
    {
        return CarbonImmutable::now(GetCurrentBroadcastAction::TIMEZONE)->startOfWeek(CarbonImmutable::MONDAY);
    }

    /**
     * @return array{from: string, to: string, entries: list<array{position: int, previous: int|null, weeks: int, plays: int, title: string, artist: string, artwork_url: string|null}>}
     */
    public function handle(Station $station): array
    {
        $end = self::publishedAt();
        $utc = fn (CarbonImmutable $time): CarbonImmutable => $time->setTimezone(config('app.timezone'));

        $previous = null;
        $covers = [];

        /** @var Collection<string, Collection<string, Collection<int, TrackPlay>>> $weeks Monday => song => plays */
        $weeks = $station->trackPlays()
            ->where('started_at', '>=', $utc($end->subWeeks(self::LOOKBACK_WEEKS)))
            ->where('started_at', '<', $utc($end))
            // Station IDs and ads have no artist.
            ->whereNotNull('artist')
            ->orderBy('started_at')
            ->get(['id', 'title', 'artist', 'artwork_url', 'listeners', 'started_at'])
            // The stream sometimes reports one play twice in a row.
            ->filter(function (TrackPlay $play) use (&$previous, &$covers): bool {
                $song = self::song($play);
                $covers[$song] = $play->artwork_url ?? $covers[$song] ?? null;
                $repeated = $song === $previous;
                $previous = $song;

                return ! $repeated;
            })
            ->groupBy([
                fn (TrackPlay $play): string => $play->started_at->setTimezone(GetCurrentBroadcastAction::TIMEZONE)->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                fn (TrackPlay $play): string => self::song($play),
            ]);

        $charts = $weeks->map(fn (Collection $songs): Collection => $songs
            ->sort(fn (Collection $a, Collection $b): int => [$b->count(), (float) $b->avg('listeners'), $b->last()->started_at]
                <=> [$a->count(), (float) $a->avg('listeners'), $a->last()->started_at])
            ->take(self::SIZE));

        $before = $charts->get($end->subWeeks(2)->toDateString(), collect())->keys();
        $entries = [];

        foreach ($charts->get($end->subWeek()->toDateString(), collect()) as $song => $plays) {
            $rank = $before->search($song, true);

            $entries[] = [
                'position' => count($entries) + 1,
                'previous' => $rank === false ? null : $rank + 1,
                'weeks' => $charts->filter(fn (Collection $chart): bool => $chart->has($song))->count(),
                'plays' => $plays->count(),
                'title' => $plays->last()->title,
                'artist' => (string) $plays->last()->artist,
                'artwork_url' => $covers[$song],
            ];
        }

        return [
            'from' => $end->subWeek()->toIso8601String(),
            'to' => $end->subSecond()->toIso8601String(),
            'entries' => $entries,
        ];
    }

    /** One song however it was typed. Titles without Latin letters normalize to nothing, so those are kept as they are. */
    private static function song(TrackPlay $play): string
    {
        $part = fn (string $value): string => SyncNowPlayingAction::normalize($value) ?: Str::lower($value);

        return $part($play->title).'|'.$part((string) $play->artist);
    }
}
