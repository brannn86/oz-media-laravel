<?php

namespace App\Jobs;

use App\Actions\Concerns\BroadcastsSafely;
use App\Events\Chat\ChatMessageUpdated;
use App\Models\ChatMessage;
use App\Models\Station;
use App\Support\YouTube\YouTubeClient;
use App\Support\YouTube\YouTubeException;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;

/**
 * Posts a station's pending website messages to its YouTube live chat, as the
 * connected channel: `[Website] Bran: hi · Sari: halo`.
 *
 * Dispatched a couple of seconds after a message is sent, so messages sent
 * together go as one post (each post costs 20 of the 10,000 daily quota units).
 * A message is never split, and one that waited over two minutes is dropped
 * rather than posted late. Failed messages stay on the website; only their
 * status changes, which the sender sees.
 */
class PostChatToYouTube implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use BroadcastsSafely, Queueable;

    public const BUNDLE_SECONDS = 2;

    private const STALE_MINUTES = 2;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [2, 5, 10, 30];

    public function __construct(public readonly Station $station) {}

    public function uniqueId(): string
    {
        return (string) $this->station->id;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        // One poster per station, so a message is never posted twice.
        return [(new WithoutOverlapping((string) $this->station->id))->releaseAfter(3)->expireAfter(60)];
    }

    public function handle(YouTubeClient $youtube): void
    {
        $this->failStale();

        $liveChatId = YouTubeClient::liveChatId($this->station);

        while (($pending = $this->pending())->isNotEmpty()) {
            if ($liveChatId === null) {
                $this->mark($pending, 'failed');

                return;
            }

            [$bundle, $text] = self::bundle($pending);

            try {
                $youtube->insertMessage($this->station, $liveChatId, $text);
            } catch (YouTubeException $e) {
                if ($e->isTemporary()) {
                    throw $e; // Retried with backoff; the messages stay pending.
                }

                if ($e->isChatGone()) {
                    YouTubeClient::rememberLiveState($this->station, null);
                }

                report($e);
                $this->mark($pending, 'failed');

                return;
            }

            $this->mark($bundle, 'sent');
        }
    }

    public function failed(): void
    {
        $this->mark($this->pending(), 'failed');
    }

    /**
     * The oldest pending messages that fit in one YouTube message, and that message.
     *
     * @param  Collection<int, ChatMessage>  $pending
     * @return array{0: Collection<int, ChatMessage>, 1: string}
     */
    public static function bundle(Collection $pending): array
    {
        $bundle = new Collection;
        $text = '';

        foreach ($pending as $message) {
            $line = Str::limit($message->authorName(), 40, '').': '.$message->body;
            $next = $text === '' ? YouTubeClient::WEBSITE_PREFIX.$line : $text.' · '.$line;

            if ($text !== '' && mb_strlen($next) > YouTubeClient::MAX_LENGTH) {
                break;
            }

            $bundle->push($message);
            $text = $next;
        }

        // A long message on its own is cut to fit.
        return [$bundle, Str::limit($text, YouTubeClient::MAX_LENGTH - 1, '…')];
    }

    /**
     * @return Collection<int, ChatMessage>
     */
    private function pending(): Collection
    {
        return $this->station->chatMessages()
            ->where('youtube_status', 'pending')
            ->with('user')
            ->orderBy('id')
            ->limit(50)
            ->get();
    }

    private function failStale(): void
    {
        $this->mark(
            $this->station->chatMessages()
                ->where('youtube_status', 'pending')
                ->where('created_at', '<', now()->subMinutes(self::STALE_MINUTES))
                ->with('user')
                ->get(),
            'failed',
        );
    }

    /**
     * @param  Collection<int, ChatMessage>  $messages
     */
    private function mark(Collection $messages, string $status): void
    {
        if ($messages->isEmpty()) {
            return;
        }

        ChatMessage::query()->whereKey($messages->modelKeys())->update(['youtube_status' => $status]);

        // Only failures are shown (to the sender), so only they go out live.
        if ($status === 'failed') {
            foreach ($messages as $message) {
                $message->youtube_status = $status;
                $this->broadcastSafely(new ChatMessageUpdated($message->setRelation('station', $this->station)));
            }
        }
    }
}
