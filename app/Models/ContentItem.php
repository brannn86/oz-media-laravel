<?php

namespace App\Models;

use App\Enums\ContentPillar;
use App\Enums\ContentStage;
use App\Enums\ContentType;
use App\Enums\DashboardRole;
use App\Enums\MediaType;
use App\Notifications\Dashboard\ContentItemNotification;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Database\Factories\ContentItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * One piece of Digital content moving through the SOP workflow.
 *
 * The SOP rules live here, so the forms, the kanban and the tests share them:
 * - every stage change is logged (content_stage_logs);
 * - Quality Control needs the Drive link (nothing only on personal phones), and Approval is
 *   only reached from Quality Control (SOP Bab 4: Produksi → QC → Approval);
 * - Publishing and Evaluation need an approval, which only exists in those stages;
 * - Evaluation needs the post link and publish time (Publishing Log, Bab 6-3; calendar, Bab 3-1)
 *   and the pre-publishing check (Bab 6-1), which lives only in Publishing/Evaluation like an approval;
 * - commercial content passes Content Brief only with Marketing & Sales' brief (Bab 3-4);
 * - a substantial edit while in Publishing sends the item back to Approval (SOP 5-3).
 *
 * @property int $id
 * @property int $department_id
 * @property int|null $production_id
 * @property string $title
 * @property string|null $objective
 * @property string|null $target_audience
 * @property ContentPillar $pillar
 * @property list<string> $platforms
 * @property string $format
 * @property MediaType|null $media_type
 * @property ContentType $content_type
 * @property string|null $caption
 * @property int $pic_id
 * @property int $approver_id
 * @property Carbon $deadline
 * @property Carbon|null $publish_at
 * @property ContentStage $stage
 * @property string|null $drive_url
 * @property string|null $published_url
 * @property int|null $program_id
 * @property int|null $announcer_id
 * @property int|null $event_id
 * @property Carbon|null $approval_requested_at
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 * @property array<string, string|null>|null $commercial_brief
 * @property Carbon|null $publish_checked_at
 * @property int|null $publish_checked_by
 */
#[Fillable([
    'department_id', 'production_id', 'media_type', 'title', 'objective', 'target_audience', 'pillar', 'platforms', 'format', 'content_type',
    'caption', 'pic_id', 'approver_id', 'deadline', 'publish_at', 'drive_url', 'published_url',
    'program_id', 'announcer_id', 'event_id', 'commercial_brief',
])]
class ContentItem extends Model
{
    /** @use HasFactory<ContentItemFactory> */
    use HasFactory;

    /** Marketing & Sales' official brief for commercial content, required fields (SOP Tim Digital Bab 3-4). */
    public const COMMERCIAL_BRIEF = [
        'client' => 'Nama klien atau brand',
        'objective' => 'Tujuan kampanye',
        'key_message' => 'Materi dan pesan utama',
        'deliverables' => 'Deliverable yang dijanjikan',
        'schedule' => 'Jadwal publikasi',
        'client_requirements' => 'Ketentuan khusus dari klien',
        'sales_pic' => 'PIC Marketing & Sales',
    ];

    /** What the PIC makes sure of before publishing (SOP Tim Digital Bab 6-1); the approval itself is enforced. */
    public const PUBLISH_CHECKLIST = [
        'caption' => 'Caption dan informasi sudah benar',
        'spelling' => 'Ejaan dan tata bahasa sudah diperiksa',
        'brand' => 'Gaya dan identitas OZ sesuai standar',
        'rights' => 'Foto, video, dan musik memiliki izin penggunaan yang diperlukan',
        'tags' => 'Tag akun, hashtag, link, dan CTA sudah benar',
        'format' => 'Format dan ukuran sesuai platform',
        'schedule' => 'Jadwal publikasi sesuai Content Calendar',
    ];

    /** Paid or sponsored content only (Bab 6-1, Etika Pariwara Indonesia). */
    public const PUBLISH_CHECK_PAID = ['paid_label' => 'Diberi label Paid Partnership atau penanda #iklan'];

    /** Changing any of these after approval needs a new approval. */
    public const SUBSTANTIAL = ['title', 'objective', 'format', 'platforms', 'content_type', 'caption', 'drive_url'];

    protected $attributes = [
        'stage' => 'planning',
    ];

    /** Note for the next stage log entry (set by moveTo/approve/requestRevision). */
    private ?string $stageNote = null;

    protected function casts(): array
    {
        return [
            'pillar' => ContentPillar::class,
            'platforms' => 'array',
            'content_type' => ContentType::class,
            'stage' => ContentStage::class,
            'deadline' => 'datetime',
            'publish_at' => 'datetime',
            'approval_requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'media_type' => MediaType::class,
            'commercial_brief' => 'array',
            'publish_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ContentItem $item): void {
            if ($item->exists && $item->stage === ContentStage::Publishing && $item->isDirty(self::SUBSTANTIAL)) {
                $item->stage = ContentStage::Approval;
                $item->stageNote ??= 'Perubahan substansial setelah disetujui: perlu persetujuan ulang.';
            }

            // An approval only lives in Publishing/Evaluation: moving back clears it.
            if (! $item->stage->needsApproval()) {
                $item->approved_at = null;
                $item->approved_by = null;
                $item->publish_checked_at = null;
                $item->publish_checked_by = null;
            } elseif ($item->approved_at === null) {
                throw ValidationException::withMessages([
                    'stage' => 'Konten belum disetujui, jadi belum bisa masuk ke '.$item->stage->getLabel().'.',
                ]);
            }

            if ($item->isDirty('stage') && in_array($item->stage, [ContentStage::Qc, ContentStage::Approval], true) && blank($item->drive_url)) {
                // SOP: nothing only on personal phones; the material must be in the archive to be checked.
                throw ValidationException::withMessages(['stage' => 'Isi link Google Drive dulu sebelum masuk '.$item->stage->getLabel().'.']);
            }

            // Publishing Log (SOP Bab 4, 6-3) and the calendar's publish time (Bab 3-1): recorded before monitoring starts.
            if ($item->isDirty('stage') && $item->stage === ContentStage::Evaluation && (blank($item->published_url) || $item->publish_at === null)) {
                throw ValidationException::withMessages(['stage' => 'Isi link postingan dan jadwal tayang dulu sebelum masuk Monitoring & Evaluasi.']);
            }

            if ($item->isDirty('stage') && $item->stage === ContentStage::Evaluation && $item->publish_checked_at === null) {
                throw ValidationException::withMessages(['stage' => 'Lakukan Cek sebelum publikasi dulu (SOP Bab 6-1).']);
            }

            $pastBrief = array_search($item->stage, ContentStage::cases(), true) > array_search(ContentStage::Brief, ContentStage::cases(), true);
            if ($item->isDirty('stage') && $pastBrief && ($missing = $item->missingCommercialBrief())) {
                throw ValidationException::withMessages(['stage' => 'Konten komersial butuh brief resmi Marketing & Sales. Lengkapi dulu: '.implode(', ', $missing).'.']);
            }

            if ($item->isDirty('stage') && $item->stage === ContentStage::Approval) {
                // From Publishing only by a substantial edit (above), which needs a new approval, not a new QC.
                if (! $item->exists || ! in_array($item->getOriginal('stage'), [ContentStage::Qc, ContentStage::Publishing], true)) {
                    throw ValidationException::withMessages(['stage' => 'Konten harus lolos Quality Control dulu sebelum masuk Approval.']);
                }

                $item->approval_requested_at = now();
            }
        });

        static::created(function (ContentItem $item): void {
            $item->logStage(null);

            if ($item->pic_id !== auth()->id()) {
                $item->pic->notify(new ContentItemNotification($item, ContentItemNotification::ASSIGNED));
            }
        });

        static::updated(function (ContentItem $item): void {
            if ($item->wasChanged('stage')) {
                $item->logStage($item->getOriginal('stage'));
            }

            if ($item->wasChanged('pic_id') && $item->pic_id !== auth()->id()) {
                $item->pic->notify(new ContentItemNotification($item, ContentItemNotification::ASSIGNED));
            }

            if ($item->stage === ContentStage::Qc && $item->wasChanged('stage')) {
                $item->qcReviewers()->each->notify(new ContentItemNotification($item, ContentItemNotification::QC));
            }

            if ($item->stage === ContentStage::Approval && $item->wasChanged(['stage', 'approver_id'])) {
                $item->approver->notify(new ContentItemNotification($item, ContentItemNotification::APPROVAL));
            }
        });
    }

    /** The production this is a version (turunan) of, if any (SOP Tim Produksi Bab 4-2). */
    /** @return BelongsTo<Production, $this> */
    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function moveTo(ContentStage $stage, ?string $note = null): void
    {
        $this->stageNote = $note;
        $this->stage = $stage;
        $this->save();
    }

    /** Setujui: only from Approval, by someone allowed to approve this content type. Moves it to Publishing. */
    public function approve(User $by, ?string $note = null): void
    {
        Gate::forUser($by)->authorize('approve', $this);

        $this->stageNote = $note ?: 'Disetujui';
        $this->forceFill([
            'stage' => ContentStage::Publishing,
            'approved_at' => now(),
            'approved_by' => $by->id,
        ])->save();
    }

    /** Minta Revisi: back to Editing with the reason, and the PIC is told. */
    /** Starts the stage-log note of a QC fix request; the monthly report counts QC passes by it. */
    public const QC_FIX_NOTE = 'Perbaikan QC: ';

    /** Lolos QC: from Quality Control to Approval, by a QC reviewer. */
    public function passQc(User $by, ?string $note = null): void
    {
        Gate::forUser($by)->authorize('qc', $this);

        $this->moveTo(ContentStage::Approval, $note ?: 'Lolos QC');
    }

    /** Minta Perbaikan: back to Editing with what to fix, and the PIC is told (SOP 5-3). */
    public function requestQcFix(User $by, string $note): void
    {
        Gate::forUser($by)->authorize('qc', $this);

        $this->moveTo(ContentStage::Editing, self::QC_FIX_NOTE.$note);
        $this->pic->notify(new ContentItemNotification($this, ContentItemNotification::QC_FIX, $note));
    }

    /**
     * Who is told an item waits for QC: the department's Content Strategists (SOP RACI: QC A/R),
     * or its Head when it has none. Not the person who sent it.
     *
     * @return Collection<int, User>
     */
    public function qcReviewers(): Collection
    {
        $inDepartment = fn (DashboardRole $role) => User::role($role->value)
            ->whereHas('departments', fn (Builder $query) => $query->whereKey($this->department_id))
            ->whereKeyNot(auth()->id() ?? 0)
            ->get();

        $strategists = $inDepartment(DashboardRole::ContentStrategist);

        return $strategists->isNotEmpty() ? $strategists : $inDepartment(DashboardRole::DigitalHead);
    }

    /** Starts the stage-log note of a revision request; the monthly report counts revisions by it. */
    public const REVISION_NOTE = 'Minta revisi: ';

    public function requestRevision(User $by, string $note): void
    {
        Gate::forUser($by)->authorize('approve', $this);

        $this->moveTo(ContentStage::Editing, self::REVISION_NOTE.$note);
        $this->pic->notify(new ContentItemNotification($this, ContentItemNotification::REVISION, $note));
    }

    /** When the approval SLA runs out; null outside Approval or for types decided by urgency. */
    public function approvalDueAt(): ?CarbonImmutable
    {
        $minutes = $this->content_type->slaMinutes();

        if ($this->stage !== ContentStage::Approval || $minutes === null || $this->approval_requested_at === null) {
            return null;
        }

        return WorkingHours::addMinutes($this->approval_requested_at, $minutes);
    }

    public function isApprovalOverdue(): bool
    {
        return $this->approvalDueAt()?->isPast() === true;
    }

    /**
     * Items the user may see: everything with ViewAll, else only their own (PIC).
     * shortcut: ViewAll spans every department, scope by department_user when a second department goes live.
     *
     * @param  Builder<ContentItem>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('ViewAll:ContentItem')) {
            $query->where('pic_id', $user->id);
        }
    }

    /**
     * Past the deadline and not yet published.
     *
     * @param  Builder<ContentItem>  $query
     */
    /**
     * Required fields of the commercial brief still empty; none for other content types.
     *
     * @return list<string>
     */
    public function missingCommercialBrief(): array
    {
        if ($this->content_type !== ContentType::Komersial) {
            return [];
        }

        return array_values(array_filter(self::COMMERCIAL_BRIEF,
            fn (string $label, string $key): bool => blank($this->commercial_brief[$key] ?? null), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * The points of the pre-publishing check for this item.
     *
     * @return array<string, string>
     */
    public function publishChecklist(): array
    {
        return $this->content_type === ContentType::Komersial ? [...self::PUBLISH_CHECKLIST, ...self::PUBLISH_CHECK_PAID] : self::PUBLISH_CHECKLIST;
    }

    /** Cek sebelum publikasi: the PIC (or a Strategist/Head) confirms every point of Bab 6-1. */
    public function confirmPublishCheck(User $by): void
    {
        Gate::forUser($by)->authorize('checkPublish', $this);

        $this->publish_checked_at = now();
        $this->publish_checked_by = $by->id;
        $this->save();
    }

    /** @return BelongsTo<User, $this> */
    public function publishCheckedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publish_checked_by');
    }

    /**
     * A warning when the brief came in (or, still in Planning, will come in) later than SOP Tim Digital
     * Bab 4 asks: ≥ 7 working days before publishing for video, ≥ 3 for design. The SOP marks the
     * timing as a proposal, so this only warns. Measured to the publish time, else the deadline.
     */
    public function briefLeadWarning(): ?string
    {
        $required = $this->media_type?->briefLeadDays();

        if ($required === null || $this->stage->needsApproval()) {
            return null;
        }

        $publishAt = $this->publish_at ?? $this->deadline;
        $briefedAt = $this->stageLogs()->where('to_stage', ContentStage::Brief)->oldest('id')->value('created_at');
        $waiting = $briefedAt === null && $this->stage === ContentStage::Planning;
        $days = WorkingHours::workingDaysBetween($briefedAt ? Carbon::parse($briefedAt) : ($waiting ? now() : $this->created_at), $publishAt);

        if ($days >= $required) {
            return null;
        }

        $rule = "SOP: brief {$this->media_type->getLabel()} minimal {$required} hari kerja sebelum tayang.";

        return $waiting
            ? "Tinggal {$days} hari kerja sampai tayang dan brief belum masuk. {$rule}"
            : "Brief masuk {$days} hari kerja sebelum tayang. {$rule}";
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->where('deadline', '<', now())
            ->whereNotIn('stage', [ContentStage::Publishing->value, ContentStage::Evaluation->value]);
    }

    private function logStage(?ContentStage $from): void
    {
        $this->stageLogs()->create([
            'from_stage' => $from,
            'to_stage' => $this->stage,
            'user_id' => auth()->id(),
            'note' => $this->stageNote,
        ]);

        $this->stageNote = null;
    }

    /**
     * @return HasMany<ContentStageLog, $this>
     */
    public function stageLogs(): HasMany
    {
        return $this->hasMany(ContentStageLog::class)->latest('id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<Announcer, $this>
     */
    public function announcer(): BelongsTo
    {
        return $this->belongsTo(Announcer::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
