<?php

namespace App\Filament\Dashboard\Resources\Productions\Pages;

use App\Filament\Dashboard\Resources\Productions\ProductionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProduction extends EditRecord
{
    protected static string $resource = ProductionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->modalDescription('Turunannya tidak ikut terhapus, hanya tidak lagi terhubung ke produksi ini.'),
        ];
    }
}
