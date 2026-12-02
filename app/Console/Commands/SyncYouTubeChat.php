<?php

namespace App\Console\Commands;

use App\Actions\Chat\ImportYouTubeChatAction;
use App\Models\Station;
use App\Support\YouTube\YouTubeClient;
use App\Support\YouTube\YouTubeException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Copies YouTube live chat into each connected station's website chat.
 *
 * Runs every minute from the scheduler and stays up for most of it: it checks
 * whether the channel is live (every two minutes, 1 quota unit), then holds
 * YouTube's chat stream open until the minute is nearly over (5 units per
 * connection). Where it stopped is kept, so the next run carries on without
 * gaps or repeats. Website → YouTube is the PostChatToYouTube job.
 */
class SyncYouTubeChat extends Command
{
    protected $signature = 'oz:youtube-sync {--seconds=50 : How long to stay connected}';

    protected $description = 'Copy YouTube live chat into the website chat of connected stations';

    private const CHECK_EVERY_SECONDS = 120;

    /** On joining a broadcast's chat, older messages are history and skipped. */
    private const BACKLOG_SECONDS = 120;

    /** Polling fallback (5 units a call): never more often than this. */
    private const POLL_MIN_SECONDS = 15;

    private const NO_STREAM_KEY = 'youtube:stream-unsupported';

    public function handle(YouTubeClient $youtube, ImportYouTubeChatAction $import): int
    {
        if (! YouTubeClient::isConfigured() || YouTubeClient::quotaExceeded()) {
            return self::SUCCESS;
        }

        $deadline = time() + (int) $this->option('seconds');

        // shortcut: stations share the minute one after another; fine while only OZ Bandung is connected,
        // run one process per station if several go live at once.
        foreach (Station::query()->whereNotNull('youtube_refresh_token')->get() as $station) {
            try {
                $this->sync($station, $youtube, $import, $deadline);
            } catch (YouTubeException $e) {
                $this->handleError($station, $e);
            }
        }

        return self::SUCCESS;
    }

    private function sync(Station $station, YouTubeClient $youtube, ImportYouTubeChatAction $import, int $deadline): void
    {
        $state = YouTubeClient::liveState($station);

        if ($state === null || time() - $state['checked_at'] >= self::CHECK_EVERY_SECONDS) {
            $state = ['live_chat_id' => $youtube->activeBroadcast($station)['live_chat_id'] ?? null, 'checked_at' => time()];
            YouTubeClient::rememberLiveState($station, $state);
        }

        $liveChatId = $state['live_chat_id'];

        if ($liveChatId === null) {
            return;
        }

        $tokenKey = "youtube:{$station->id}:page-token:{$liveChatId}";
        $since = Cache::has($tokenKey) ? null : now()->subSeconds(self::BACKLOG_SECONDS);

        $onPage = function (array $page) use ($station, $import, $tokenKey, &$since): void {
            $import->handle($station, $page['items'] ?? [], $since);
            $since = null;

            if (isset($page['nextPageToken'])) {
                Cache::put($tokenKey, $page['nextPageToken'], now()->addHours(12));
            }
        };

        if (! Cache::has(self::NO_STREAM_KEY)) {
            try {
                $youtube->streamMessages($station, $liveChatId, Cache::get($tokenKey), $onPage, max(1, $deadline - time()));

                return;
            } catch (YouTubeException $e) {
                // Only "this endpoint isn't available" falls back to polling; anything else is a real error.
                if (! in_array($e->status, [400, 404, 405, 501], true) || $e->isChatGone()) {
                    throw $e;
                }

                report($e);
                Cache::put(self::NO_STREAM_KEY, true, now()->addDay());
            }
        }

        while (time() < $deadline) {
            $page = $youtube->listMessages($station, $liveChatId, Cache::get($tokenKey));
            $onPage($page);

            $wait = max(self::POLL_MIN_SECONDS, (int) ceil(($page['pollingIntervalMillis'] ?? 0) / 1000));

            if (time() + $wait >= $deadline) {
                return;
            }

            sleep($wait);
        }
    }

    private function handleError(Station $station, YouTubeException $e): void
    {
        if ($e->isRevoked()) {
            // Revoked in the Google account, or expired: Station Settings asks for a reconnect.
            $station->forceFill(['youtube_refresh_token' => null])->save();
            YouTubeClient::forgetConnection($station);
            $this->warn("{$station->name}: YouTube connection revoked; connect the channel again.");

            return;
        }

        if ($e->isChatGone()) {
            // The broadcast ended: look again on the next run.
            YouTubeClient::rememberLiveState($station, null);

            return;
        }

        if (! $e->isTemporary() && $e->reason !== 'quotaExceeded') {
            report($e);
        }

        $this->warn("{$station->name}: {$e->getMessage()}");
    }
}
