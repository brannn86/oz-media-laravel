<?php

namespace App\Events\Chat;

use App\Http\Resources\ChatMessageResource;
use App\Models\ChatMessage;

/**
 * A message changed in place (for now: it could not be sent to YouTube).
 */
class ChatMessageUpdated extends ChatEvent
{
    public function __construct(public readonly ChatMessage $message)
    {
        parent::__construct($message->station);
    }

    public function broadcastAs(): string
    {
        return 'chat.message.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['message' => ChatMessageResource::make($this->message)->resolve()];
    }
}
