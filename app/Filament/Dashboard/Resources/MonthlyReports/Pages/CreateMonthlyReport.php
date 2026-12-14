<?php

namespace App\Filament\Dashboard\Resources\MonthlyReports\Pages;

use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMonthlyReport extends CreateRecord
{
    protected static string $resource = MonthlyReportResource::class;

    /** Straight to editing, where the month's figures are shown. */
    protected function getRedirectUrl(): string
    {
        return MonthlyReportResource::getUrl('edit', ['record' => $this->record]);
    }
}
