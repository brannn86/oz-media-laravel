<?php

namespace App\Filament\Dashboard\Resources\MonthlyReports\Pages;

use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportActions;
use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use App\Models\MonthlyReport;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property MonthlyReport $record
 */
class EditMonthlyReport extends EditRecord
{
    protected static string $resource = MonthlyReportResource::class;

    public function getTitle(): string
    {
        return 'Laporan '.$this->record->monthLabel();
    }

    public function getSubheading(): ?string
    {
        return $this->record->revision_note ? 'Dikembalikan management: '.$this->record->revision_note : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...MonthlyReportActions::all(),
            DeleteAction::make(),
        ];
    }
}
