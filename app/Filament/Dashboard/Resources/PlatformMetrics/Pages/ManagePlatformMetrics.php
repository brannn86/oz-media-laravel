<?php

namespace App\Filament\Dashboard\Resources\PlatformMetrics\Pages;

use App\Filament\Dashboard\Resources\PlatformMetrics\PlatformMetricResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePlatformMetrics extends ManageRecords
{
    protected static string $resource = PlatformMetricResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
