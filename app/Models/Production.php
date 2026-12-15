<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One production activity (an interview, an event, a studio moment) that yields several
 * content versions, "turunan" (SOP Tim Produksi Bab 4-2: one production, many materials).
 * Each version is a ContentItem with its own platform, PIC, deadline, QC and approval.
 *
 * @property int $id
 * @property int $department_id
 * @property string $title
 * @property Carbon|null $scheduled_at
 * @property string|null $brief
 * @property string|null $location_talent
 * @property string|null $usage_rights
 * @property string|null $drive_url
 * @property int|null $pic_id
 */
#[Fillable([
    'department_id', 'title', 'scheduled_at', 'brief', 'location_talent', 'usage_rights', 'drive_url',
    'pic_id', 'program_id', 'announcer_id', 'event_id',
])]
class Production extends Model
{
    /** Production SOP 12-4: average versions per production, starting target. */
    public const TARGET_VERSIONS = 5;

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
        ];
    }

    /** @return HasMany<ContentItem, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ContentItem::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** PIC Produksi; when empty the Head is accountable (SOP RACI). */
    /** @return BelongsTo<User, $this> */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    /** @return BelongsTo<Program, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** @return BelongsTo<Announcer, $this> */
    public function announcer(): BelongsTo
    {
        return $this->belongsTo(Announcer::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Everything for those who see all content; otherwise productions they run or have a version in.
     *
     * @param  Builder<Production>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('ViewAll:ContentItem')) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('pic_id', $user->id)
            ->orWhereHas('versions', fn (Builder $query) => $query->where('pic_id', $user->id)));
    }
}
