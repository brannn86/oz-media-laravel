<?php

namespace App\Actions\Chat;

use App\Actions\Concerns\BroadcastsSafely;
use App\Events\Chat\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\Station;
use App\Support\ProfanityFilter;
use App\Support\YouTube\YouTubeClient;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Copies a page of YouTube live chat into the station's website chat.
 *
 * Only text messages. Skipped: the site's own posts coming back ("[Website] …"
 * from the connected channel), messages already copied (also ones a moderator
 * deleted since), authors muted in Studio Mode, and on a fresh connection
 * anything older than $since. Blocked words are masked like website messages.
 */
class ImportYouTubeChatAction
{
    use BroadcastsSafely;

    public function __construct(private readonly ProfanityFilter $filter) {}

    /**
     * @param  list<array<string, mixed>>  $items  liveChatMessage resources
     * @return int how many were copied in
     */
    public function handle(Station $station, array $items, ?CarbonInterface $since = null): int
    {
        $known = ChatMessage::withTrashed()
            ->whereIn('youtube_id', array_column($items, 'id'))
            ->pluck('youtube_id')
            ->flip();

        $imported = 0;

        foreach ($items as $item) {
            $snippet = $item['snippet'] ?? [];
            $author = $item['authorDetails'] ?? [];
            $id = $item['id'] ?? null;
            $channelId = $author['channelId'] ?? $snippet['authorChannelId'] ?? null;
            $text = (string) ($snippet['textMessageDetails']['messageText'] ?? $snippet['displayMessage'] ?? '');
            $body = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $text)), (int) config('oz.chat.max_length'), '…');

            if (! is_string($id) || ! is_string($channelId) || ($snippet['type'] ?? null) !== 'textMessageEvent' || $body === '') {
                continue;
            }

            $isEcho = $channelId === $station->youtube_channel_id && str_starts_with($text, YouTubeClient::WEBSITE_PREFIX);
            $isOld = $since && isset($snippet['publishedAt']) && Carbon::parse($snippet['publishedAt'])->lt($since);

            if ($isEcho || $isOld || $known->has($id) || Cache::has(ChatMessage::youTubeMuteKey($channelId))) {
                continue;
            }

            $avatar = $author['profileImageUrl'] ?? null;

            try {
                $message = $station->chatMessages()->create([
                    'source' => ChatMessage::SOURCE_YOUTUBE,
                    'youtube_id' => $id,
                    'author_channel_id' => $channelId,
                    'author_name' => Str::limit(trim((string) ($author['displayName'] ?? '')), 60, '') ?: 'YouTube viewer',
                    'author_avatar' => is_string($avatar) && str_starts_with($avatar, 'https://') && strlen($avatar) <= 500 ? $avatar : null,
                    'body' => $this->filter->clean($body),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue; // Copied by another run in the meantime.
            }

            $message->setRelation('user', null)->setRelation('station', $station);
            $this->broadcastSafely(new ChatMessageSent($message));
            $imported++;
        }

        return $imported;
    }
}
