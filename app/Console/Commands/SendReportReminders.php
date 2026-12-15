<?php

namespace App\Console\Commands;

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Enums\ReportStatus;
use App\Filament\Dashboard\Widgets\WeeklyOutput;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\MonthlyReport;
use App\Models\User;
use App\Notifications\Dashboard\ReportReminderNotification;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * The SOP's reporting rhythm (Tim Digital Bab 4, 10-2): on Monday the weekly report with last
 * week's numbers; on the 1st working day the monthly report starts; on the 5th it is due, if
 * not submitted yet. Sent to whoever drafts reports in the department (Head, Analyst).
 */
class SendReportReminders extends Command
{
    protected $signature = 'oz:report-reminders';

    protected $description = 'Email the team dashboard weekly and monthly report reminders (SOP reporting rhythm)';

    public function handle(): int
    {
        $today = CarbonImmutable::now(WorkingHours::TIMEZONE)->startOfDay();

        if ($today->isWeekend()) {
            return self::SUCCESS;
        }

        foreach (Department::all() as $department) {
            $reporters = $this->reporters($department);

            if ($reporters->isEmpty()) {
                continue;
            }

            if ($today->isMonday()) {
                Notification::send($reporters, new ReportReminderNotification(ReportReminderNotification::WEEKLY, $this->weekly($department, $today->subWeek())));
            }

            $lastMonth = $today->subMonthNoOverflow()->startOfMonth();
            $submitted = MonthlyReport::query()
                ->where('department_id', $department->id)
                ->whereDate('month', $lastMonth)
                ->where('status', '!=', ReportStatus::Draft)
                ->exists();
            $due = WorkingHours::nthWorkingDayOfMonth($today, 5);
            $data = ['month' => $lastMonth->locale('id')->translatedFormat('F Y'), 'due' => $due->locale('id')->translatedFormat('l, d F Y')];

            if (! $submitted && $today->isSameDay(WorkingHours::nthWorkingDayOfMonth($today, 1))) {
                Notification::send($reporters, new ReportReminderNotification(ReportReminderNotification::MONTH_START, $data));
            }

            if (! $submitted && $today->isSameDay($due)) {
                Notification::send($reporters, new ReportReminderNotification(ReportReminderNotification::MONTH_DUE, $data));
            }
        }

        $this->components->info('Report reminders checked.');

        return self::SUCCESS;
    }

    /**
     * Dashboard users of the department who may draft the monthly report.
     *
     * @return Collection<int, User>
     */
    private function reporters(Department $department): Collection
    {
        return User::permission('Update:MonthlyReport')
            ->whereHas('departments', fn ($query) => $query->whereKey($department->id))
            ->get()
            ->filter(fn (User $user): bool => $user->isDashboardUser())
            ->values();
    }

    /**
     * Last week's numbers for the Monday meeting (SOP 10-2: produced and published, late, waiting).
     *
     * @return array{week: string, lines: list<string>}
     */
    private function weekly(Department $department, CarbonImmutable $lastWeek): array
    {
        $targets = WeeklyOutput::targets($department);
        $counts = WeeklyOutput::counts($department, $lastWeek);
        $start = $lastWeek->startOfWeek();

        $lines = collect($targets)
            ->map(fn (array $target, string $platform): string => ContentPlatform::from($platform)->getLabel().': '.$counts[$platform]
                .' tayang (target '.$target['min'].'–'.$target['max'].'/'.($target['period'] === 'month' ? 'bulan, dihitung sebulan' : 'minggu').')')
            ->values();

        $inDepartment = ContentItem::query()->where('department_id', $department->id);
        $waiting = (clone $inDepartment)->where('stage', ContentStage::Approval)->get();

        $lines->push('Lewat deadline sekarang: '.(clone $inDepartment)->overdue()->count().' konten');
        $lines->push('Menunggu persetujuan: '.$waiting->count().' konten, '.$waiting->filter->isApprovalOverdue()->count().' lewat SLA');
        $lines->push('Menunggu Quality Control: '.(clone $inDepartment)->where('stage', ContentStage::Qc)->count().' konten');

        return [
            'week' => $start->locale('id')->translatedFormat('d M').' – '.$start->addDays(6)->locale('id')->translatedFormat('d M Y'),
            'lines' => $lines->all(),
        ];
    }
}
