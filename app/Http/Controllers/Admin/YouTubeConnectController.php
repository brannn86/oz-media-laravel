<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\StationSettings;
use App\Http\Controllers\Controller;
use App\Models\Station;
use App\Support\YouTube\YouTubeClient;
use App\Support\YouTube\YouTubeException;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Connects a station's YouTube channel for live chat sync (Station Settings > Streaming).
 *
 * Google's authorization code flow with offline access; the refresh token is
 * stored encrypted on the station and never leaves the server.
 */
class YouTubeConnectController extends Controller
{
    public function redirect(Request $request, Station $station, YouTubeClient $youtube): RedirectResponse
    {
        abort_unless(YouTubeClient::isConfigured(), 404);
        abort_unless(StationSettings::canAccess(), 403);

        $state = Str::random(40);
        $request->session()->put('youtube_oauth', ['state' => $state, 'station' => $station->id]);

        return redirect()->away($youtube->authorizationUrl($state));
    }

    public function callback(Request $request, YouTubeClient $youtube): RedirectResponse
    {
        abort_unless(YouTubeClient::isConfigured(), 404);
        abort_unless(StationSettings::canAccess(), 403);

        $pending = $request->session()->pull('youtube_oauth');

        // Single use, and must match the browser that started it (CSRF).
        abort_unless(is_array($pending) && hash_equals($pending['state'], (string) $request->query('state')), 403);

        $station = Station::query()->findOrFail($pending['station']);
        $back = redirect(StationSettings::getUrl(['station' => $station->slug]));

        if (! $request->filled('code')) {
            return $this->fail($back, 'YouTube was not connected.');
        }

        try {
            $tokens = $youtube->exchangeCode((string) $request->query('code'));

            if (! str_contains($tokens['scope'], YouTubeClient::SCOPE)) {
                return $this->fail($back, 'Allow "Manage your YouTube account" on Google\'s screen, so the site can post to the live chat.');
            }

            if (blank($tokens['refresh_token'])) {
                return $this->fail($back, 'Google did not give a lasting permission. Try connecting again.');
            }

            $channel = $youtube->channel($tokens['access_token']);
        } catch (YouTubeException $e) {
            report($e);

            return $this->fail($back, 'YouTube was not connected: '.$e->getMessage());
        }

        $previous = $station->youtube_refresh_token;

        $station->forceFill([
            'youtube_refresh_token' => $tokens['refresh_token'],
            'youtube_channel_id' => $channel['id'],
            'youtube_channel_title' => $channel['title'],
        ])->save();

        YouTubeClient::forgetConnection($station);

        if ($previous && $previous !== $tokens['refresh_token']) {
            $youtube->revoke($previous);
        }

        Notification::make()->title("YouTube channel connected: {$channel['title']}")->success()->send();

        return $back;
    }

    private function fail(RedirectResponse $back, string $message): RedirectResponse
    {
        Notification::make()->title($message)->danger()->persistent()->send();

        return $back;
    }
}
