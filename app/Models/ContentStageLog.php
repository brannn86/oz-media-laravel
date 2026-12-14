<?php

namespace App\Models;

use App\Enums\ContentStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One move of a content item between stages; written by ContentItem only.
 *
 * @property int $id
 * @property int $content_item_id
 * @property ContentStage|null $from_stage
 * @property ContentStage $to_stage
 * @property int|null $user_id
 * @property string|null $note
 * @property Carbon $created_at
 */
#[Fillable(['from_stage', 'to_stage', 'user_id', 'note'])]
class ContentStageLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'from_stage' => ContentStage::class,
            'to_stage' => ContentStage::class,
        ];
    }

    /**
     * @return BelongsTo<ContentItem, $this>
     */
    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
