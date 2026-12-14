<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MonthlyReport;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The monthly report as one printable page; "Simpan sebagai PDF" in the browser's print dialog makes the PDF.
 */
class PrintMonthlyReportController extends Controller
{
    public function __invoke(MonthlyReport $report): View
    {
        Gate::authorize('view', $report);

        return view('dashboard.monthly-report-print', [
            'report' => $report->load(['department', 'submittedBy', 'approvedBy']),
            'figures' => $report->currentFigures(),
        ]);
    }
}
