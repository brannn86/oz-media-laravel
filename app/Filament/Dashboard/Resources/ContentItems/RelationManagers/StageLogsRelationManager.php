<?php

namespace App\Filament\Dashboard\Resources\ContentItems\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Attributes\On;

/**
 * The stage log, read-only: written by ContentItem on every move.
 */
class StageLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'stageLogs';

    protected static ?string $title = 'Riwayat tahap';

    /** Re-render when the item moves (fired by ContentItemActions and EditContentItem). */
    #[On('stage-changed')]
    public function refreshLogs(): void {}

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->paginated([10, 25])
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
                TextColumn::make('from_stage')->label('Dari')->badge()->placeholder('Baru'),
                TextColumn::make('to_stage')->label('Ke')->badge(),
                TextColumn::make('user.name')->label('Oleh')->placeholder('Sistem'),
                TextColumn::make('note')->label('Catatan')->wrap()->placeholder('—'),
            ]);
    }
}
