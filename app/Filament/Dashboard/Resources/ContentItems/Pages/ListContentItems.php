<?php

namespace App\Filament\Dashboard\Resources\ContentItems\Pages;

use App\Enums\ContentStage;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Models\ContentItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListContentItems extends ListRecords
{
    protected static string $resource = ContentItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'mine' => Tab::make('Tugas Saya')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('pic_id', auth()->id())),
            'qc' => Tab::make('Perlu QC')
                ->visible(fn (): bool => auth()->user()->can('QC:ContentItem'))
                ->badge(fn (): ?int => ContentItem::query()->where('stage', ContentStage::Qc)->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('stage', ContentStage::Qc)),
            'approval' => Tab::make('Perlu Persetujuan')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('approver_id', auth()->id())->where('stage', ContentStage::Approval)),
            'all' => Tab::make('Semua')
                ->visible(fn (): bool => auth()->user()->can('ViewAll:ContentItem')),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return 'mine';
    }
}
