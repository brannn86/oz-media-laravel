<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\MonthlyReport;
use App\Models\User;

/**
 * Analyst and Head write drafts, the Head submits, management approves or returns.
 */
class MonthlyReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:MonthlyReport');
    }

    public function view(User $user, MonthlyReport $report): bool
    {
        return $user->can('ViewAny:MonthlyReport');
    }

    public function create(User $user): bool
    {
        return $user->can('Update:MonthlyReport');
    }

    public function update(User $user, MonthlyReport $report): bool
    {
        return $report->status === ReportStatus::Draft && $user->can('Update:MonthlyReport');
    }

    public function delete(User $user, MonthlyReport $report): bool
    {
        return $report->status === ReportStatus::Draft && $user->can('Submit:MonthlyReport');
    }

    public function submit(User $user, MonthlyReport $report): bool
    {
        return $report->status === ReportStatus::Draft && $user->can('Submit:MonthlyReport');
    }

    /** Setujui and Kembalikan. */
    public function approve(User $user, MonthlyReport $report): bool
    {
        return $report->status === ReportStatus::Submitted && $user->can('Approve:MonthlyReport');
    }
}
