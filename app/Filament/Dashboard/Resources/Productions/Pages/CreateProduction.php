<?php

namespace App\Filament\Dashboard\Resources\Productions\Pages;

use App\Filament\Dashboard\Resources\Productions\ProductionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduction extends CreateRecord
{
    protected static string $resource = ProductionResource::class;

    /** Straight to the edit page, where the versions are listed. */
    protected function getRedirectUrl(): string
    {
        return ProductionResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
