<?php

namespace App\Filament\Dashboard\Resources\ContentItems;

use App\Filament\Dashboard\Resources\ContentItems\Pages\CreateContentItem;
use App\Filament\Dashboard\Resources\ContentItems\Pages\EditContentItem;
use App\Filament\Dashboard\Resources\ContentItems\Pages\ListContentItems;
use App\Filament\Dashboard\Resources\ContentItems\RelationManagers\StageLogsRelationManager;
use App\Filament\Dashboard\Resources\ContentItems\Schemas\ContentItemForm;
use App\Filament\Dashboard\Resources\ContentItems\Tables\ContentItemsTable;
use App\Models\ContentItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContentItemResource extends Resource
{
    protected static ?string $model = ContentItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'konten';

    protected static ?string $pluralModelLabel = 'Konten';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return ContentItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContentItemsTable::configure($table);
    }

    /**
     * @return Builder<ContentItem>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->visibleTo(auth()->user())
            ->with(['pic', 'approver']);
    }

    public static function getRelations(): array
    {
        return [
            StageLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentItems::route('/'),
            'create' => CreateContentItem::route('/create'),
            'edit' => EditContentItem::route('/{record}/edit'),
        ];
    }
}
