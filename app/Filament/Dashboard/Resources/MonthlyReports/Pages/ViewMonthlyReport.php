<?php

namespace App\Filament\Dashboard\Resources\MonthlyReports\Pages;

use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportActions;
use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use App\Models\MonthlyReport;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * @property MonthlyReport $record
 */
class ViewMonthlyReport extends ViewRecord
{
    protected static string $resource = MonthlyReportResource::class;

    public function getTitle(): string
    {
        return 'Laporan '.$this->record->monthLabel();
    }

    public function getSubheading(): string
    {
        return 'Status: '.$this->record->status->getLabel()
            .($this->record->revision_note ? ' · dikembalikan: '.$this->record->revision_note : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            ...MonthlyReportActions::all(),
            EditAction::make(),
        ];
    }
}
