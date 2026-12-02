<?php

namespace App\Console\Commands;

use App\Events\StationStreamStatusUpdated;
use App\Models\Station;
use App\Support\VideoStream;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds the video a station's YouTube channel is live with, for stations whose
 * video URL is a live_stream?channel= link, and pushes it to open players.
 *
 * Reads the channel's public /live page, so it needs no API key and costs no quota.
 */
class DetectYouTubeLive extends Command
{
    protected $signature = 'oz:youtube-live';

    protected $description = "Find the video each station's YouTube channel is live with";

    public function handle(): int
    {
        foreach (Station::query()->whereNotNull('stream_video_url')->get() as $station) {
            $channel = VideoStream::youTubeChannelId($station->stream_video_url);

            if ($channel === null) {
                continue;
            }

            try {
                $live = $this->liveVideoId($channel);
            } catch (Throwable $e) {
                // Keep the last answer; it expires on its own if YouTube stays unreachable.
                $this->warn("{$station->name}: {$e->getMessage()}");

                continue;
            }

            $key = VideoStream::liveVideoKey($channel);
            $changed = Cache::get($key) !== $live;

            $live === null ? Cache::forget($key) : Cache::put($key, $live, now()->addMinutes(5));

            if ($changed) {
                StationStreamStatusUpdated::dispatch($station);
            }
        }

        return self::SUCCESS;
    }

    private function liveVideoId(string $channel): ?string
    {
        $html = Http::timeout(10)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0', 'Accept-Language' => 'en'])
            ->get("https://www.youtube.com/channel/{$channel}/live")
            ->throw()
            ->body();

        // While live, /live is the broadcast's watch page; otherwise the channel page (or an upcoming one).
        if (! str_contains($html, '"isLive":true')
            || ! preg_match('#<link rel="canonical" href="https://www\.youtube\.com/watch\?v=([A-Za-z0-9_-]{11})"#', $html, $m)) {
            return null;
        }

        return $m[1];
    }
}
