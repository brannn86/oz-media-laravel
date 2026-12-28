<?php

namespace App\Actions\NowPlaying;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Finds a song's album cover on iTunes (Indonesian store), or on Deezer when
 * iTunes doesn't have it. Only a result with the same artist and title counts:
 * no cover is better than the wrong one.
 */
class FindSongCoverAction
{
    private const TIMEOUT_SECONDS = 3;

    public function handle(string $title, ?string $artist): ?string
    {
        // Station IDs and ads have no artist.
        if ($artist === null || self::words($title) === '' || self::mainArtist($artist) === '') {
            return null;
        }

        $clean = self::mainArtist($artist).' '.self::words($title);
        $itunes = fn (string $term): array => ['term' => $term, 'country' => 'ID', 'entity' => 'song', 'limit' => 15];

        // All at once, so the sync never waits longer than one timeout. In order of preference.
        $responses = Http::pool(fn (Pool $pool) => [
            $pool->as('itunes')->timeout(self::TIMEOUT_SECONDS)->get('https://itunes.apple.com/search', $itunes($clean)),
            $pool->as('itunes-raw')->timeout(self::TIMEOUT_SECONDS)->get('https://itunes.apple.com/search', $itunes("{$artist} {$title}")),
            $pool->as('deezer')->timeout(self::TIMEOUT_SECONDS)->get('https://api.deezer.com/search', ['q' => $clean, 'limit' => 15]),
        ]);

        foreach (['itunes', 'itunes-raw', 'deezer'] as $source) {
            $response = $responses[$source] ?? null;

            // A failed request comes back as an exception.
            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $songs = $response->json($source === 'deezer' ? 'data' : 'results');

            foreach (is_array($songs) ? $songs : [] as $song) {
                $foundTitle = (string) data_get($song, $source === 'deezer' ? 'title' : 'trackName');
                $foundArtist = (string) data_get($song, $source === 'deezer' ? 'artist.name' : 'artistName');
                // Apple serves any size; the search only lists up to 100px.
                $cover = $source === 'deezer'
                    ? (string) data_get($song, 'album.cover_big')
                    : str_replace('100x100bb', '600x600bb', (string) data_get($song, 'artworkUrl100'));

                if (str_starts_with($cover, 'https://') && strlen($cover) <= 500
                    && ! preg_match('/karaoke|tribute/i', "{$foundTitle} {$foundArtist}")
                    && self::sameTitle($title, $foundTitle)
                    && self::sameArtist($artist, $foundArtist)) {
                    return $cover;
                }
            }
        }

        return null;
    }

    /** One typo per ten letters is fine ("Nothing Last(s) Forever"), another number isn't ("Part 2"). */
    private static function sameTitle(string $played, string $found): bool
    {
        $played = str_replace(' ', '', self::words($played));
        $found = str_replace(' ', '', self::words($found));

        return preg_replace('/\D/', '', $played) === preg_replace('/\D/', '', $found)
            && levenshtein($played, $found) <= intdiv(strlen($played), 10);
    }

    /** Either name may list more artists than the other. */
    private static function sameArtist(string $played, string $found): bool
    {
        $main = self::mainArtist($played);
        $played = self::words($played);
        $found = self::words($found);

        return $found !== ''
            && (str_contains(" {$found} ", " {$main} ") || str_contains(" {$played} ", " {$found} "));
    }

    private static function mainArtist(string $artist): string
    {
        return self::words((preg_split('/[,&;\/]/', $artist) ?: [$artist])[0]);
    }

    /** Plain words, without "feat. ..." and with "Jr" spelled out. */
    private static function words(string $value): string
    {
        $value = SyncNowPlayingAction::normalize($value);
        $value = preg_replace('/ (feat|ft|featuring) .*$/', '', $value) ?? $value;

        return preg_replace('/\bjr\b/', 'junior', $value) ?? $value;
    }
}
