<?php

namespace App\Filament\Resources\CrewMembers\Pages;

use App\Filament\Resources\CrewMembers\CrewMemberResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCrewMembers extends ManageRecords
{
    protected static string $resource = CrewMemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add crew member'),
        ];
    }
}
