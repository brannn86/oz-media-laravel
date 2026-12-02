<?php

namespace App\Support\YouTube;

use App\Models\Station;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The YouTube Data API for live chat sync, as the station's connected channel.
 *
 * OAuth is its own Google client (services.youtube), separate from listener
 * sign-in, so the YouTube permission screen never reaches listeners.
 * https://developers.google.com/youtube/v3/live/docs
 */
class YouTubeClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/youtube.force-ssl';

    /** How website messages start on YouTube; the sync also uses it to skip their echo. */
    public const WEBSITE_PREFIX = '[Website] ';

    /** YouTube's limit for one chat message. */
    public const MAX_LENGTH = 200;

    private const API = 'https://www.googleapis.com/youtube/v3';

    // The streaming endpoint is only served from this host.
    private const STREAM_API = 'https://youtube.googleapis.com/youtube/v3';

    private const QUOTA_KEY = 'youtube:quota-exceeded';

    public static function isConfigured(): bool
    {
        return filled(config('services.youtube.client_id')) && filled(config('services.youtube.client_secret'));
    }

    public static function redirectUri(): string
    {
        return config('services.youtube.redirect') ?: route('filament.admin.youtube.callback');
    }

    /**
     * The live chat to sync with, as last seen by oz:youtube-sync; null when not live.
     * Read from the cache only, so web requests never wait on YouTube.
     */
    public static function liveChatId(Station $station): ?string
    {
        return Cache::get(self::liveKey($station))['live_chat_id'] ?? null;
    }

    /**
     * @return array{live_chat_id: string|null, checked_at: int}|null
     */
    public static function liveState(Station $station): ?array
    {
        return Cache::get(self::liveKey($station));
    }

    /**
     * @param  array{live_chat_id: string|null, checked_at: int}|null  $state
     */
    public static function rememberLiveState(Station $station, ?array $state): void
    {
        // Expires on its own if the sync stops, so the site stops queueing for YouTube.
        $state === null
            ? Cache::forget(self::liveKey($station))
            : Cache::put(self::liveKey($station), $state, now()->addMinutes(10));
    }

    /** After connecting, disconnecting or losing the channel: nothing cached for it may be used again. */
    public static function forgetConnection(Station $station): void
    {
        Cache::forget(self::tokenKey($station));
        Cache::forget(self::liveKey($station));
    }

    public static function quotaExceeded(): bool
    {
        return Cache::has(self::QUOTA_KEY);
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.youtube.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            // Always ask, so Google always returns a refresh token.
            'prompt' => 'consent',
            'include_granted_scopes' => 'false',
            'state' => $state,
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string|null, scope: string}
     */
    public function exchangeCode(string $code): array
    {
        $response = $this->send(fn () => Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('services.youtube.client_id'),
            'client_secret' => config('services.youtube.client_secret'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]));

        return [
            'access_token' => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'scope' => (string) $response->json('scope'),
        ];
    }

    /**
     * The channel an access token acts as.
     *
     * @return array{id: string, title: string}
     */
    public function channel(string $accessToken): array
    {
        $item = $this->send(fn () => Http::withToken($accessToken)->timeout(10)
            ->get(self::API.'/channels', ['part' => 'snippet', 'mine' => 'true']))->json('items.0');

        if (! is_array($item)) {
            throw new YouTubeException('This Google account has no YouTube channel.');
        }

        return ['id' => (string) $item['id'], 'title' => (string) ($item['snippet']['title'] ?? '')];
    }

    public function revoke(string $token): void
    {
        try {
            Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The connected channel's live broadcast right now, if any (1 unit).
     *
     * @return array{video_id: string, live_chat_id: string}|null
     */
    public function activeBroadcast(Station $station): ?array
    {
        $items = $this->api($station, fn (PendingRequest $http) => $http->get(self::API.'/liveBroadcasts', [
            'part' => 'id,snippet,status',
            'broadcastStatus' => 'active',
            'broadcastType' => 'all',
            'maxResults' => 5,
        ]))->json('items', []);

        foreach ($items as $item) {
            $chatId = $item['snippet']['liveChatId'] ?? null;

            // A private broadcast is not something listeners can watch.
            if (is_string($chatId) && ($item['status']['privacyStatus'] ?? 'public') !== 'private') {
                return ['video_id' => (string) $item['id'], 'live_chat_id' => $chatId];
            }
        }

        return null;
    }

    /**
     * Holds liveChatMessages.streamList open (5 units per connection) and hands
     * each page to $onPage until YouTube ends it or $seconds run out.
     *
     * @param  callable(array<string, mixed>): void  $onPage
     */
    public function streamMessages(Station $station, string $liveChatId, ?string $pageToken, callable $onPage, int $seconds): void
    {
        $response = $this->api($station, fn (PendingRequest $http) => $http
            ->withOptions(['stream' => true, 'read_timeout' => 5])
            ->timeout($seconds + 5)
            ->get(self::STREAM_API.'/liveChat/messages/stream', array_filter([
                'liveChatId' => $liveChatId,
                'part' => 'id,snippet,authorDetails',
                'maxResults' => 200,
                'pageToken' => $pageToken,
            ])));

        $body = $response->toPsrResponse()->getBody();
        $parser = new JsonArrayStream;
        $deadline = microtime(true) + $seconds;

        try {
            while (! $body->eof() && microtime(true) < $deadline) {
                foreach ($parser->push($body->read(8192)) as $page) {
                    // An error can also arrive inside the stream.
                    if (isset($page['error'])) {
                        throw $this->exception($page);
                    }
                    $onPage($page);
                }
            }
        } finally {
            $body->close();
        }
    }

    /**
     * One page of liveChatMessages.list (5 units), the fallback when streaming is refused.
     *
     * @return array<string, mixed>
     */
    public function listMessages(Station $station, string $liveChatId, ?string $pageToken): array
    {
        return $this->api($station, fn (PendingRequest $http) => $http->get(self::API.'/liveChat/messages', array_filter([
            'liveChatId' => $liveChatId,
            'part' => 'id,snippet,authorDetails',
            'maxResults' => 200,
            'pageToken' => $pageToken,
        ])))->json();
    }

    /**
     * Posts to the live chat as the connected channel (20 units). Returns YouTube's message id.
     */
    public function insertMessage(Station $station, string $liveChatId, string $text): string
    {
        return (string) $this->api($station, fn (PendingRequest $http) => $http->post(self::API.'/liveChat/messages?part=snippet', [
            'snippet' => [
                'liveChatId' => $liveChatId,
                'type' => 'textMessageEvent',
                'textMessageDetails' => ['messageText' => $text],
            ],
        ]))->json('id');
    }

    /**
     * A call as the station's channel. A 401 refreshes the access token and retries once.
     *
     * @param  callable(PendingRequest): Response  $call
     */
    private function api(Station $station, callable $call): Response
    {
        if (self::quotaExceeded()) {
            throw new YouTubeException('The YouTube API quota is used up for today.', 'quotaExceeded', 403);
        }

        try {
            return $this->send(fn () => $call(Http::withToken($this->accessToken($station))->timeout(15)));
        } catch (YouTubeException $e) {
            if ($e->status !== 401) {
                throw $e;
            }

            Cache::forget(self::tokenKey($station));

            return $this->send(fn () => $call(Http::withToken($this->accessToken($station))->timeout(15)));
        }
    }

    /**
     * An access token from the stored refresh token, reused until a minute before it expires.
     */
    private function accessToken(Station $station): string
    {
        if ($cached = Cache::get(self::tokenKey($station))) {
            return $cached;
        }

        if (blank($station->youtube_refresh_token)) {
            throw new YouTubeException('No YouTube channel is connected.', 'invalid_grant');
        }

        $response = $this->send(fn () => Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.youtube.client_id'),
            'client_secret' => config('services.youtube.client_secret'),
            'refresh_token' => $station->youtube_refresh_token,
            'grant_type' => 'refresh_token',
        ]));

        $token = (string) $response->json('access_token');
        Cache::put(self::tokenKey($station), $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new YouTubeException('YouTube could not be reached: '.$e->getMessage());
        }

        if ($response->failed()) {
            $exception = $this->exception((array) $response->json(), $response->status());

            if ($exception->reason === 'quotaExceeded') {
                // The daily quota resets at midnight Pacific time.
                Cache::put(self::QUOTA_KEY, true, Carbon::now('America/Los_Angeles')->addDay()->startOfDay());
            }

            throw $exception;
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function exception(array $body, int $status = 0): YouTubeException
    {
        $error = $body['error'] ?? null;

        // OAuth errors are a plain string ("invalid_grant"); API errors an object with a reason.
        if (is_string($error)) {
            return new YouTubeException((string) ($body['error_description'] ?? $error), $error, $status);
        }

        return new YouTubeException(
            (string) ($error['message'] ?? 'YouTube request failed'),
            $error['errors'][0]['reason'] ?? null,
            $status ?: (int) ($error['code'] ?? 0),
        );
    }

    private static function liveKey(Station $station): string
    {
        return "youtube:{$station->id}:live";
    }

    private static function tokenKey(Station $station): string
    {
        return "youtube:{$station->id}:access-token";
    }
}
