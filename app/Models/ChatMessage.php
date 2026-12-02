<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStation;
use Carbon\CarbonImmutable;
use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

/**
 * A live chat message on a station. Deleting (moderation) is a soft delete.
 *
 * Website messages have a user. YouTube messages (source youtube, copied in by
 * oz:youtube-sync) have none: they carry their YouTube author instead.
 *
 * @property int $id
 * @property int $station_id
 * @property int|null $user_id
 * @property string $body
 * @property bool $is_pinned
 * @property string $source website or youtube
 * @property string|null $youtube_id
 * @property string|null $author_name
 * @property string|null $author_avatar
 * @property string|null $author_channel_id
 * @property string|null $youtube_status pending, sent or failed (website messages sent while YouTube is live)
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['station_id', 'user_id', 'body', 'is_pinned', 'source', 'youtube_id', 'author_name', 'author_avatar', 'author_channel_id', 'youtube_status'])]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use BelongsToStation, HasFactory, SoftDeletes;

    public const SOURCE_WEBSITE = 'website';

    public const SOURCE_YOUTUBE = 'youtube';

    protected $attributes = [
        'source' => self::SOURCE_WEBSITE,
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopePinned(Builder $query): void
    {
        $query->where('is_pinned', true);
    }

    public function isFromYouTube(): bool
    {
        return $this->source === self::SOURCE_YOUTUBE;
    }

    public function authorName(): string
    {
        return $this->user->name ?? $this->author_name ?? '?';
    }

    public function authorAvatar(): ?string
    {
        return $this->user ? $this->user->avatar_url : $this->author_avatar;
    }

    /**
     * A muted website listener, or a YouTube author muted from Studio Mode
     * (kept in the cache for the mute's length; oz:youtube-sync skips them).
     */
    public function isAuthorMuted(): bool
    {
        return $this->user
            ? $this->user->isChatMuted()
            : $this->author_channel_id !== null && Cache::has(self::youTubeMuteKey($this->author_channel_id));
    }

    public static function youTubeMuteKey(string $channelId): string
    {
        return "chat:youtube-muted:{$channelId}";
    }
}
