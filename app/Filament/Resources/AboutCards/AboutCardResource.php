<?php

namespace App\Filament\Resources\AboutCards;

use App\Filament\NavigationGroup;
use App\Filament\Resources\AboutCards\Pages\ManageAboutCards;
use App\Filament\Support\StationFields;
use App\Models\AboutCard;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The cards on a station's About page; each opens its own page.
 */
class AboutCardResource extends Resource
{
    protected static ?string $model = AboutCard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Station;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'About cards';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                StationFields::select()->columnSpanFull(),
                ...StationFields::titleAndSlug(),
                SpatieMediaLibraryFileUpload::make('cover')
                    ->collection('cover')
                    ->image()
                    ->imageEditor()
                    ->maxSize(4096)
                    ->helperText('5:4, like the program covers. Without one, the title shows on yellow.'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Inactive cards and their pages are hidden from the site.')
                    ->default(true),
                RichEditor::make('body')
                    ->label('Page content')
                    ->fileAttachmentsDirectory('stations/about')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                SpatieMediaLibraryImageColumn::make('cover')
                    ->collection('cover')
                    ->conversion('thumb')->label('')->square()->imageSize(48),
                TextColumn::make('title')->searchable()->weight('medium'),
                StationFields::column(),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->filters([
                StationFields::filter(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAboutCards::route('/'),
        ];
    }
}
