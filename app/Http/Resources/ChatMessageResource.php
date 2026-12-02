<?php

namespace App\Http\Resources;

use App\Models\ChatMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A chat message as listeners, Studio Mode and the mobile app see it.
 * Also the payload of the chat broadcast events.
 *
 * YouTube messages (source youtube) have no website account: `user` then
 * describes their YouTube author, with a null id.
 *
 * @mixin ChatMessage
 */
class ChatMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'is_pinned' => $this->is_pinned,
            'source' => $this->source,
            'youtube_status' => $this->youtube_status,
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => $this->user
                ? ListenerResource::make($this->user)->resolve($request)
                : ['id' => null, 'name' => $this->authorName(), 'avatar_url' => $this->author_avatar, 'is_staff' => false],
        ];
    }
}
