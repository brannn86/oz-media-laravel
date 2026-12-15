<?php

namespace App\Filament\Dashboard\Resources\Productions\RelationManagers;

use App\Enums\ContentPlatform;
use App\Enums\ContentType;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Filament\Dashboard\Resources\ContentItems\Schemas\ContentItemForm;
use App\Models\ContentItem;
use App\Models\Production;
use Filament\Actions\AssociateAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DissociateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The versions (turunan) of a production. Each is an ordinary content item with its own
 * platform, PIC, deadline, QC and approval; this list is the production's "daftar turunan".
 */
class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Turunan';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return ContentItemForm::configure($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Satu produksi, banyak materi: buat semua turunan yang direncanakan sebelum produksi (SOP Tim Produksi Bab 4-2). Target: rata-rata minimal '.$this->getOwnerRecord()->department->versionsTarget().' turunan per produksi.')
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user())->with('pic'))
            ->defaultSort('deadline')
            ->recordTitleAttribute('title')
            ->recordUrl(fn (ContentItem $record): string => ContentItemResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('title')->label('Judul')->wrap()->weight('medium')
                    ->description(fn (ContentItem $record): string => $record->format),
                TextColumn::make('platforms')
                    ->label('Platform')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => ContentPlatform::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('stage')->label('Tahap')->badge(),
                TextColumn::make('pic.name')->label('PIC'),
                TextColumn::make('deadline')->dateTime('d M Y H:i'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah turunan')
                    ->modalHeading('Tambah turunan')
                    ->modalWidth(Width::SevenExtraLarge)
                    ->fillForm(fn (): array => $this->versionDefaults()),
                AssociateAction::make()
                    ->label('Hubungkan konten yang ada')
                    ->authorize(fn (): bool => auth()->user()->can('Update:ContentItem'))
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->whereNull('production_id')->visibleTo(auth()->user())),
            ])
            ->recordActions([
                // Filament checks no policy for these on a has-many: linking is a manager's call, like assigning a PIC.
                DissociateAction::make()->label('Lepas')->authorize(fn (): bool => auth()->user()->can('Update:ContentItem')),
            ]);
    }

    /**
     * A new version starts from the production: same title, people and links; the rest is per platform.
     * Not the Drive link: each version needs its own final file (SOP Bab 10-3), checked before QC.
     *
     * @return array<string, mixed>
     */
    private function versionDefaults(): array
    {
        /** @var Production $production */
        $production = $this->getOwnerRecord();

        return [
            'title' => $production->title.' — ',
            'content_type' => ContentType::Rutin->value,
            'pic_id' => $production->pic_id ?? auth()->id(),
            'department_id' => $production->department_id,
            'program_id' => $production->program_id,
            'announcer_id' => $production->announcer_id,
            'event_id' => $production->event_id,
        ];
    }
}
