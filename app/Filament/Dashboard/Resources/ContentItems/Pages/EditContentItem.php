<?php

namespace App\Filament\Dashboard\Resources\ContentItems\Pages;

use App\Filament\Dashboard\Resources\ContentItems\ContentItemActions;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Models\ContentItem;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property ContentItem $record
 */
class EditContentItem extends EditRecord
{
    protected static string $resource = ContentItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...ContentItemActions::all(),
            DeleteAction::make(),
        ];
    }

    public function getSubheading(): string
    {
        $due = $this->record->approvalDueAt();

        return 'Tahap: '.$this->record->stage->getLabel()
            .($due ? ' · batas persetujuan '.$due->translatedFormat('D d M H:i').' WIB' : '');
    }
}
