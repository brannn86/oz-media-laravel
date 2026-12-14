<?php

namespace App\Filament\Dashboard\Resources\MonthlyReports\Pages;

use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMonthlyReports extends ListRecords
{
    protected static string $resource = MonthlyReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Buat laporan'),
        ];
    }
}
