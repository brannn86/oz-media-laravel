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

    /** A substantial edit may have moved the item back to Approval. */
    protected function afterSave(): void
    {
        $this->dispatch('stage-changed');
    }

    public function getSubheading(): string
    {
        $due = $this->record->approvalDueAt();

        $brief = $this->record->briefLeadWarning();

        return 'Tahap: '.$this->record->stage->getLabel()
            .($due ? ' · batas persetujuan '.$due->translatedFormat('D d M H:i').' WIB' : '')
            .($brief ? ' · ⚠ '.$brief : '')
            .($this->record->publish_checked_at ? ' · dicek sebelum publikasi oleh '.$this->record->publishCheckedBy?->name.', '.$this->record->publish_checked_at->translatedFormat('d M H:i') : '');
    }
}
