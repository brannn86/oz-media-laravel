<?php

namespace App\Filament\Dashboard\Widgets;

use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Models\ContentItem;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Content past its deadline and not yet published (only your own unless you see everything).
 */
class OverdueContent extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Lewat deadline')
            ->query(fn () => ContentItem::query()->visibleTo(auth()->user())->overdue()->with('pic'))
            ->defaultSort('deadline')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (ContentItem $record): string => ContentItemResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('title')->label('Judul')->wrap()->weight('medium'),
                TextColumn::make('stage')->label('Tahap')->badge(),
                TextColumn::make('pic.name')->label('PIC'),
                TextColumn::make('deadline')
                    ->dateTime('d M Y H:i')
                    ->description(fn (ContentItem $record): string => $record->deadline->diffForHumans())
                    ->color('danger'),
            ])
            ->emptyStateHeading('Tidak ada yang lewat deadline');
    }
}
