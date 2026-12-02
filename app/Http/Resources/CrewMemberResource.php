<?php

namespace App\Http\Resources;

use App\Models\CrewMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A crew member, shaped like an announcer (display_name, avatar_url, social)
 * so the announcer strip and popup render it; `role` shows under the name.
 *
 * @mixin CrewMember
 */
class CrewMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->name,
            'role' => $this->role,
            'bio' => $this->bio,
            'avatar_url' => $this->webpImageUrl('photo'),
            'social' => array_filter($this->social_links ?? [], filled(...)),
        ];
    }
}
