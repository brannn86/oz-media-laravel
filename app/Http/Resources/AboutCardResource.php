<?php

namespace App\Http\Resources;

use App\Models\AboutCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An About page card. Shaped like a program card (title + cover) so the
 * same card grid renders it. Its body is rendered by its own page.
 *
 * @mixin AboutCard
 */
class AboutCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'cover_image_url' => $this->webpImageUrl('cover'),
        ];
    }
}
