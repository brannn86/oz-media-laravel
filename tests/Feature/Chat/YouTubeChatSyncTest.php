<?php

use App\Actions\Chat\ImportYouTubeChatAction;
use App\Actions\Chat\ModerateChatAction;
use App\Enums\AdminRole;
use App\Events\Chat\ChatMessageSent;
use App\Events\Chat\ChatMessageUpdated;
use App\Events\StationStreamStatusUpdated;
use App\Filament\Pages\StationSettings;
use App\Filament\Pages\StudioMode;
use App\Http\Resources\StreamStatusResource;
use App\Jobs\PostChatToYouTube;
use App\Models\ChatMessage;
use App\Models\Station;
use App\Models\User;
use App\Support\YouTube\JsonArrayStream;
use App\Support\YouTube\YouTubeClient;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

const OZ_CHANNEL = 'UCdc4ztl0di-Fv58CI5TK73w';

beforeEach(function () {
    Event::fake([ChatMessageSent::class, ChatMessageUpdated::class]);
    config(['services.youtube.client_id' => 'yt-client', 'services.youtube.client_secret' => 'yt-secret']);

    $this->station = Station::factory()->create([
        'slug' => 'oz-bandung',
        'youtube_refresh_token' => 'refresh-1',
        'youtube_channel_id' => OZ_CHANNEL,
        'youtube_channel_title' => 'OZ Radio Bandung',
    ]);
    Cache::put("youtube:{$this->station->id}:access-token", 'access-1', 3600);
});

/** A liveChatMessage resource as YouTube sends it. */
function ytItem(string $id, string $text, string $channel = 'UCviewer', array $extra = []): array
{
    return array_replace_recursive([
        'id' => $id,
        'snippet' => [
            'type' => 'textMessageEvent',
            'publishedAt' => now()->toIso8601String(),
            'textMessageDetails' => ['messageText' => $text],
        ],
        'authorDetails' => [
            'channelId' => $channel,
            'displayName' => 'Sari',
            'profileImageUrl' => 'https://yt3.ggpht.com/sari.jpg',
        ],
    ], $extra);
}

function goLive(Station $station): void
{
    YouTubeClient::rememberLiveState($station, ['live_chat_id' => 'chat-1', 'checked_at' => time()]);
}

it('parses the growing JSON array of a chat stream, whatever the chunks', function () {
    $stream = new JsonArrayStream;
    $text = '[{"items":[{"id":"a","t":"brace } and \\" quote"}]},'."\n".'{"items":[]}]';

    $pages = [];
    foreach (str_split($text, 7) as $chunk) {
        array_push($pages, ...$stream->push($chunk));
    }

    expect($pages)->toHaveCount(2)
        ->and($pages[0]['items'][0]['t'])->toBe('brace } and " quote');
});

describe('YouTube → website', function () {
    it('copies text messages in under their YouTube author', function () {
        $count = app(ImportYouTubeChatAction::class)->handle($this->station, [ytItem('yt-1', 'Halo OZ!')]);

        $message = ChatMessage::sole();
        expect($count)->toBe(1)
            ->and($message->source)->toBe('youtube')
            ->and($message->user_id)->toBeNull()
            ->and($message->authorName())->toBe('Sari')
            ->and($message->body)->toBe('Halo OZ!');
        Event::assertDispatched(ChatMessageSent::class);

        $this->getJson('/api/v1/stations/oz-bandung/chat')
            ->assertJsonPath('data.0.source', 'youtube')
            ->assertJsonPath('data.0.user.id', null)
            ->assertJsonPath('data.0.user.name', 'Sari');
    });

    it('skips our own echo, repeats, deleted messages, muted authors, old history and non-text events', function () {
        $import = app(ImportYouTubeChatAction::class);
        $import->handle($this->station, [ytItem('yt-1', 'first')]);
        ChatMessage::sole()->delete();
        app(ModerateChatAction::class)->muteYouTubeAuthor('UCmuted', 10);

        $count = $import->handle($this->station, [
            ytItem('yt-echo', '[Website] Bran: hi', OZ_CHANNEL),
            ytItem('yt-1', 'first'),
            ytItem('yt-muted', 'spam', 'UCmuted'),
            ytItem('yt-old', 'old', extra: ['snippet' => ['publishedAt' => now()->subMinutes(10)->toIso8601String()]]),
            ytItem('yt-super', 'money', extra: ['snippet' => ['type' => 'superChatEvent']]),
            ytItem('yt-owner', 'Typed on YouTube by the host', OZ_CHANNEL),
        ], since: now()->subMinutes(2));

        expect($count)->toBe(1)
            ->and(ChatMessage::query()->pluck('youtube_id')->all())->toBe(['yt-owner']);
    });

    it('streams the chat of a live broadcast into the website chat', function () {
        Http::fake([
            '*/liveBroadcasts*' => Http::response(['items' => [['id' => 'video-1', 'snippet' => ['liveChatId' => 'chat-1'], 'status' => ['privacyStatus' => 'public']]]]),
            '*/liveChat/messages/stream*' => Http::response('['.json_encode(['items' => [ytItem('yt-1', 'Dari YouTube')], 'nextPageToken' => 'p2']).']'),
        ]);

        $this->artisan('oz:youtube-sync', ['--seconds' => 2])->assertSuccessful();

        expect(ChatMessage::sole()->body)->toBe('Dari YouTube')
            ->and(YouTubeClient::liveChatId($this->station))->toBe('chat-1')
            ->and(Cache::get("youtube:{$this->station->id}:page-token:chat-1"))->toBe('p2');
    });

    it('does nothing more while the channel is not live', function () {
        Http::fake(['*/liveBroadcasts*' => Http::response(['items' => []])]);

        $this->artisan('oz:youtube-sync', ['--seconds' => 2])->assertSuccessful();

        Http::assertSentCount(1);
        expect(YouTubeClient::liveChatId($this->station))->toBeNull();
    });

    it('gives the player the live video from the API when the /live page shows nothing', function () {
        $this->station->update(['stream_video_url' => 'https://www.youtube.com/embed/live_stream?channel='.OZ_CHANNEL]);
        Event::fake([StationStreamStatusUpdated::class, ChatMessageSent::class]);
        Http::fake([
            'www.youtube.com/*' => Http::response('<html>Sign in to confirm you’re not a bot</html>'),
            '*/liveBroadcasts*' => Http::sequence()
                ->push(['items' => [['id' => 'video-1', 'snippet' => ['liveChatId' => 'chat-1'], 'status' => ['privacyStatus' => 'public']]]])
                ->push(['items' => []]),
            '*/liveChat/messages/stream*' => Http::response('[]'),
        ]);
        $src = fn (): string => StreamStatusResource::make($this->station->fresh())->resolve()['video']['src'];

        $this->artisan('oz:youtube-live')->assertSuccessful();
        $this->artisan('oz:youtube-sync', ['--seconds' => 1])->assertSuccessful();

        expect($src())->toBe('https://www.youtube.com/embed/video-1?autoplay=1');
        Event::assertDispatchedTimes(StationStreamStatusUpdated::class, 1);

        // Off air: back to the channel embed.
        YouTubeClient::rememberLiveState($this->station, null);
        $this->artisan('oz:youtube-sync', ['--seconds' => 1])->assertSuccessful();

        expect($src())->toBe('https://www.youtube.com/embed/live_stream?channel='.OZ_CHANNEL.'&autoplay=1');
        Event::assertDispatchedTimes(StationStreamStatusUpdated::class, 2);
    });

    it('drops a revoked connection so Station Settings asks for a reconnect', function () {
        Cache::forget("youtube:{$this->station->id}:access-token");
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->artisan('oz:youtube-sync', ['--seconds' => 2])->assertSuccessful();

        expect($this->station->refresh()->youtube_refresh_token)->toBeNull()
            ->and($this->station->youtube_channel_title)->toBe('OZ Radio Bandung');
    });
});

describe('website → YouTube', function () {
    it('queues messages for YouTube only while the station is live there', function () {
        Queue::fake();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/stations/oz-bandung/chat/messages', ['body' => 'offline'])->assertCreated()
            ->assertJsonPath('data.youtube_status', null);
        Queue::assertNothingPushed();

        goLive($this->station);
        $this->travel(5)->seconds();
        $this->postJson('/api/v1/stations/oz-bandung/chat/messages', ['body' => 'live'])->assertCreated()
            ->assertJsonPath('data.youtube_status', 'pending');
        Queue::assertPushed(PostChatToYouTube::class);
    });

    it('posts messages sent together as one YouTube message, as the channel', function () {
        goLive($this->station);
        Http::fake(['*/liveChat/messages*' => Http::response(['id' => 'posted-1'])]);
        foreach (['Bran' => 'hi', 'Rina' => 'halo'] as $name => $body) {
            ChatMessage::factory()->for($this->station)->for(User::factory()->create(['name' => $name]))->create(['body' => $body, 'youtube_status' => 'pending']);
        }

        (new PostChatToYouTube($this->station))->handle(app(YouTubeClient::class));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['snippet']['liveChatId'] === 'chat-1'
            && $request['snippet']['textMessageDetails']['messageText'] === '[Website] Bran: hi · Rina: halo');
        expect(ChatMessage::query()->pluck('youtube_status')->unique()->all())->toBe(['sent']);
    });

    it('never splits a message and keeps each post within 200 characters', function () {
        $messages = ChatMessage::factory()->for($this->station)->count(3)->create(['body' => str_repeat('a', 90)]);

        [$bundle, $text] = PostChatToYouTube::bundle($messages);

        expect($bundle)->toHaveCount(1)->and(mb_strlen($text))->toBeLessThanOrEqual(200);
    });

    it('marks messages failed when the chat has ended, and tells the sender', function () {
        goLive($this->station);
        Http::fake(['*/liveChat/messages*' => Http::response(['error' => ['code' => 403, 'message' => 'ended', 'errors' => [['reason' => 'liveChatEnded']]]], 403)]);
        $message = ChatMessage::factory()->for($this->station)->create(['youtube_status' => 'pending']);

        (new PostChatToYouTube($this->station))->handle(app(YouTubeClient::class));

        expect($message->refresh()->youtube_status)->toBe('failed')
            ->and(YouTubeClient::liveChatId($this->station))->toBeNull();
        Event::assertDispatched(ChatMessageUpdated::class);
    });

    it('drops messages that waited too long instead of posting them late', function () {
        goLive($this->station);
        Http::fake();
        $message = ChatMessage::factory()->for($this->station)->create(['youtube_status' => 'pending', 'created_at' => now()->subMinutes(5)]);

        (new PostChatToYouTube($this->station))->handle(app(YouTubeClient::class));

        Http::assertNothingSent();
        expect($message->refresh()->youtube_status)->toBe('failed');
    });

    it('keeps messages pending for a retry when YouTube has a bad moment', function () {
        goLive($this->station);
        Http::fake(['*/liveChat/messages*' => Http::response([], 503)]);
        $message = ChatMessage::factory()->for($this->station)->create(['youtube_status' => 'pending']);

        expect(fn () => (new PostChatToYouTube($this->station))->handle(app(YouTubeClient::class)))->toThrow(RuntimeException::class);
        expect($message->refresh()->youtube_status)->toBe('pending');
    });
});

describe('connecting the channel', function () {
    beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(AdminRole::Dev->value));
    });

    it('never puts the refresh token in the settings form', function () {
        expect($this->station->attributesToArray())->not->toHaveKey('youtube_refresh_token');

        Livewire::test(StationSettings::class)->assertDontSee('refresh-1');
    });

    it('stores the channel after Google sends the browser back', function () {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-2', 'refresh_token' => 'refresh-2', 'scope' => YouTubeClient::SCOPE]),
            '*/channels*' => Http::response(['items' => [['id' => OZ_CHANNEL, 'snippet' => ['title' => 'OZ MEDIANET']]]]),
            'oauth2.googleapis.com/revoke' => Http::response(),
        ]);

        $this->get(route('filament.admin.youtube.connect', $this->station))
            ->assertRedirectContains('accounts.google.com');
        $state = session('youtube_oauth.state');

        $this->get(route('filament.admin.youtube.callback', ['state' => $state, 'code' => 'code-1']))
            ->assertRedirect(StationSettings::getUrl(['station' => 'oz-bandung']));

        expect($this->station->refresh()->youtube_refresh_token)->toBe('refresh-2')
            ->and($this->station->youtube_channel_title)->toBe('OZ MEDIANET')
            ->and($this->station->getRawOriginal('youtube_refresh_token'))->not->toBe('refresh-2');
    });

    it('refuses a callback that this browser did not start', function () {
        $this->get(route('filament.admin.youtube.callback', ['state' => 'forged', 'code' => 'code-1']))->assertForbidden();
    });

    it('is only for admins who can edit station settings', function () {
        $this->actingAs(User::factory()->create());

        $this->get(route('filament.admin.youtube.connect', $this->station))->assertForbidden();
    });
});

it('lets Studio Mode mute a YouTube author', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['broadcasting.default' => 'null']);
    $this->actingAs(User::factory()->create()->assignRole(AdminRole::Editorial->value));
    app(ImportYouTubeChatAction::class)->handle($this->station, [ytItem('yt-1', 'spam spam')]);
    $message = ChatMessage::sole();

    Livewire::test(StudioMode::class)
        ->assertSee('spam spam')
        ->assertSee('YouTube')
        ->callAction(TestAction::make('mute')->arguments(['message' => $message->id]));

    expect($message->isAuthorMuted())->toBeTrue();
});
