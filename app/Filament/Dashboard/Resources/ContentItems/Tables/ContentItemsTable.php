<?php

namespace App\Filament\Dashboard\Resources\ContentItems\Tables;

use App\Enums\ContentPillar;
use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Enums\ContentType;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemActions;
use App\Filament\Dashboard\Resources\ContentItems\Schemas\ContentItemForm;
use App\Models\ContentItem;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContentItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('deadline')
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->wrap()
                    ->weight('medium')
                    ->description(fn (ContentItem $record): string => $record->pillar->getLabel().' · '.$record->format),
                TextColumn::make('stage')
                    ->label('Tahap')
                    ->badge()
                    ->sortable(),
                TextColumn::make('platforms')
                    ->label('Platform')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => ContentPlatform::tryFrom($state)?->getLabel() ?? $state)
                    ->toggleable(),
                TextColumn::make('production.title')
                    ->label('Produksi')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('content_type')
                    ->label('Jenis')
                    ->toggleable(),
                TextColumn::make('pic.name')
                    ->label('PIC'),
                TextColumn::make('approver.name')
                    ->label('Approver')
                    ->toggleable(),
                TextColumn::make('deadline')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->color(fn (ContentItem $record): ?string => $record->deadline->isPast() && ! $record->stage->needsApproval() ? 'danger' : null),
                TextColumn::make('brief_lead')
                    ->label('Brief')
                    ->state(fn (ContentItem $record): ?string => $record->briefLeadWarning() ? 'Mepet' : null)
                    ->tooltip(fn (ContentItem $record): ?string => $record->briefLeadWarning())
                    ->badge()
                    ->color('warning')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('publish_at')
                    ->label('Tayang')
                    ->dateTime('d M Y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('stage')->label('Tahap')->options(ContentStage::class)->multiple(),
                SelectFilter::make('content_type')->label('Jenis')->options(ContentType::class),
                SelectFilter::make('pillar')->label('Pilar')->options(ContentPillar::class),
                SelectFilter::make('pic_id')->label('PIC')->options(fn (): array => ContentItemForm::staff()->pluck('name', 'id')->all()),
                SelectFilter::make('production_id')->label('Produksi')->relationship('production', 'title')->searchable(),
                Filter::make('overdue')->label('Lewat deadline')->query(fn (Builder $query) => $query->overdue()),
            ])
            ->recordActions([
                ActionGroup::make(ContentItemActions::all()),
                EditAction::make(),
            ]);
    }
}
