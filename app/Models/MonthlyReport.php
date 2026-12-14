<?php

namespace App\Models;

use App\Enums\ReportStatus;
use App\Notifications\Dashboard\MonthlyReportNotification;
use App\Support\MonthlyReportFigures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A department's monthly report to management (PDF section 12).
 * Draft (analyst/Head write it) → Diajukan (Head) → Disetujui or back to Draf (management).
 * The figures are frozen when it is submitted, so an approved report never changes.
 *
 * @property int $id
 * @property int $department_id
 * @property Carbon $month First day of the month.
 * @property ReportStatus $status
 * @property string|null $why_worked
 * @property string|null $why_not
 * @property string|null $next_month_plan
 * @property list<array{content_item_id: int|string|null, reason: string|null}>|null $top_contents
 * @property int|null $leads_count
 * @property string|null $leads_notes
 * @property int|null $revenue Rupiah.
 * @property string|null $revenue_notes
 * @property array<string, mixed>|null $figures
 * @property string|null $revision_note
 * @property Carbon|null $submitted_at
 * @property int|null $submitted_by
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 */
#[Fillable([
    'department_id', 'month', 'why_worked', 'why_not', 'next_month_plan', 'top_contents',
    'leads_count', 'leads_notes', 'revenue', 'revenue_notes',
])]
class MonthlyReport extends Model
{
    public const MAX_TOP_CONTENTS = 5;

    /** The narrative management asked for: why it worked, why not, and what comes next. */
    public const REQUIRED_TO_SUBMIT = [
        'why_worked' => 'Kenapa berhasil',
        'why_not' => 'Kenapa belum berhasil',
        'next_month_plan' => 'Rencana bulan depan',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d', // serialized without a time zone shift, so forms get the same month back
            'status' => ReportStatus::class,
            'top_contents' => 'array',
            'figures' => 'array',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function monthLabel(): string
    {
        return $this->month->locale('id')->translatedFormat('F Y');
    }

    /**
     * The frozen figures once submitted, else worked out now.
     *
     * @return array<string, mixed>
     */
    public function currentFigures(): array
    {
        return $this->figures ?? $this->computeFigures();
    }

    /**
     * @return array<string, mixed>
     */
    public function computeFigures(): array
    {
        $items = ContentItem::query()->whereKey(collect($this->top_contents)->pluck('content_item_id')->filter())->get()->keyBy('id');

        return [
            ...MonthlyReportFigures::for($this->department_id, CarbonImmutable::instance($this->month)),
            'top_contents' => collect($this->top_contents)
                ->map(fn (array $pick): array => [
                    'title' => $items[$pick['content_item_id'] ?? 0]->title ?? '(konten dihapus)',
                    'url' => $items[$pick['content_item_id'] ?? 0]->published_url ?? null,
                    'reason' => $pick['reason'] ?? null,
                ])
                ->values()
                ->all(),
        ];
    }

    public function submit(User $by): void
    {
        Gate::forUser($by)->authorize('submit', $this);

        $missing = collect(self::REQUIRED_TO_SUBMIT)->filter(fn (string $label, string $field): bool => blank($this->{$field}));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['report' => 'Lengkapi dulu: '.$missing->implode(', ').'.']);
        }

        $this->forceFill([
            'status' => ReportStatus::Submitted,
            'figures' => $this->computeFigures(),
            'submitted_at' => now(),
            'submitted_by' => $by->id,
            'revision_note' => null,
        ])->save();

        User::permission('Approve:MonthlyReport')->get()
            ->filter(fn (User $user): bool => $user->isDashboardUser())
            ->each(fn (User $user) => $user->notify(new MonthlyReportNotification($this, MonthlyReportNotification::SUBMITTED)));
    }

    public function approve(User $by): void
    {
        Gate::forUser($by)->authorize('approve', $this);

        $this->forceFill(['status' => ReportStatus::Approved, 'approved_at' => now(), 'approved_by' => $by->id])->save();
        $this->submittedBy?->notify(new MonthlyReportNotification($this, MonthlyReportNotification::APPROVED));
    }

    /** Back to Draf with management's note; the figures are worked out again on the next submit. */
    public function returnForRevision(User $by, string $note): void
    {
        Gate::forUser($by)->authorize('approve', $this);

        $this->forceFill(['status' => ReportStatus::Draft, 'figures' => null, 'revision_note' => $note])->save();
        $this->submittedBy?->notify(new MonthlyReportNotification($this, MonthlyReportNotification::RETURNED, $note));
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
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
