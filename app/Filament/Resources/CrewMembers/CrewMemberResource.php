<?php

namespace App\Filament\Resources\CrewMembers;

use App\Filament\NavigationGroup;
use App\Filament\Resources\CrewMembers\Pages\ManageCrewMembers;
use App\Filament\Support\StationFields;
use App\Models\CrewMember;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
 * The people behind the scenes, shown as cards on a station's About page.
 */
class CrewMemberResource extends Resource
{
    protected static ?string $model = CrewMember::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Station;

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Crew';

    protected static ?string $modelLabel = 'crew member';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                StationFields::select()->columnSpanFull(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('role')
                    ->placeholder('Producer, Music Director, …')
                    ->maxLength(255),
                Textarea::make('bio')
                    ->rows(4)
                    ->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('photo')
                    ->collection('photo')
                    ->image()
                    ->imageEditor()
                    ->maxSize(2048)
                    ->helperText('Portrait, 4:5.'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
                TextInput::make('social_links.instagram')
                    ->label('Instagram')
                    ->url()
                    ->prefixIcon('heroicon-o-camera'),
                TextInput::make('social_links.tiktok')
                    ->label('TikTok')
                    ->url()
                    ->prefixIcon('heroicon-o-musical-note'),
                TextInput::make('social_links.x')
                    ->label('X')
                    ->url()
                    ->prefixIcon('heroicon-o-at-symbol'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                SpatieMediaLibraryImageColumn::make('photo')
                    ->collection('photo')
                    ->conversion('thumb')->label('')->circular(),
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('role')->placeholder('—'),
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
            'index' => ManageCrewMembers::route('/'),
        ];
    }
}
