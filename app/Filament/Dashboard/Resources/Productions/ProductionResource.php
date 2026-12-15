<?php

namespace App\Filament\Dashboard\Resources\Productions;

use App\Filament\Dashboard\Resources\ContentItems\Schemas\ContentItemForm;
use App\Filament\Dashboard\Resources\Productions\Pages\CreateProduction;
use App\Filament\Dashboard\Resources\Productions\Pages\EditProduction;
use App\Filament\Dashboard\Resources\Productions\Pages\ListProductions;
use App\Filament\Dashboard\Resources\Productions\RelationManagers\VersionsRelationManager;
use App\Models\Department;
use App\Models\Production;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Productions and their versions (SOP Tim Produksi Bab 4-2, 5-4, 6-5).
 */
class ProductionResource extends Resource
{
    protected static ?string $model = Production::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'produksi';

    protected static ?string $pluralModelLabel = 'Produksi';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        $isManager = fn (): bool => auth()->user()->can('Update:ContentItem');

        return $schema
            ->columns(3)
            ->components([
                Section::make('Brief produksi')
                    ->description('Satu produksi, banyak materi (SOP Tim Produksi Bab 4-2 dan 5-4).')
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Nama produksi')
                            ->placeholder('Wawancara penyiar dengan narasumber, liputan event ...')
                            ->required()
                            ->maxLength(255)
                            ->disabled(fn (): bool => ! $isManager()),
                        Textarea::make('brief')
                            ->label('Brief')
                            ->helperText('Tujuan, format dan durasi, referensi visual, kebutuhan peralatan, tenggat draf dan final. Daftar turunannya dibuat di bawah, sebelum produksi.')
                            ->rows(5),
                        Textarea::make('location_talent')
                            ->label('Lokasi, talent, narasumber')
                            ->helperText('Konfirmasi izin lokasi dan talent sebelum hari produksi (Bab 6-2).')
                            ->rows(2),
                        TextInput::make('usage_rights')
                            ->label('Hak penggunaan musik/materi pihak ketiga')
                            ->placeholder('Musik berlisensi, rilis talent sudah ditandatangani ...')
                            ->maxLength(255),
                    ]),
                Section::make('Jadwal & arsip')
                    ->columnSpan(1)
                    ->schema([
                        DateTimePicker::make('scheduled_at')
                            ->label('Jadwal produksi')
                            ->seconds(false),
                        Select::make('pic_id')
                            ->label('PIC Produksi')
                            ->helperText('Kalau kosong, Head yang bertanggung jawab (SOP RACI).')
                            ->options(fn (): array => ContentItemForm::staff()->pluck('name', 'id')->all())
                            ->searchable()
                            ->disabled(fn (): bool => ! $isManager()),
                        TextInput::make('drive_url')
                            ->label('Folder arsip produksi (Drive)')
                            ->helperText('Raw footage di-backup hari yang sama dengan shooting, beserta file sumber (Bab 10-2).')
                            ->url()
                            ->maxLength(255),
                        Select::make('department_id')
                            ->label('Departemen')
                            ->relationship('department', 'name')
                            ->default(fn (): ?int => auth()->user()->departments()->value('departments.id')
                                ?? Department::query()->where('slug', Department::DIGITAL)->value('id'))
                            ->required()
                            ->disabled(fn (): bool => ! $isManager()),
                        Select::make('program_id')->label('Program')->relationship('program', 'title')->searchable()->preload(),
                        Select::make('announcer_id')->label('Penyiar')->relationship('announcer', 'name')->searchable()->preload(),
                        Select::make('event_id')->label('Event')->relationship('event', 'title')->searchable(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Produksi')->searchable()->wrap()->weight('medium'),
                TextColumn::make('scheduled_at')->label('Jadwal')->dateTime('d M Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('pic.name')->label('PIC Produksi')->placeholder('Head'),
                TextColumn::make('versions_count')
                    ->label('Turunan')
                    ->counts('versions')
                    ->badge()
                    ->color(fn (int $state, Production $record): string => $state >= $record->department->versionsTarget() ? 'success' : 'gray'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    /**
     * @return Builder<Production>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with(['pic', 'department']);
    }

    public static function getRelations(): array
    {
        return [
            VersionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductions::route('/'),
            'create' => CreateProduction::route('/create'),
            'edit' => EditProduction::route('/{record}/edit'),
        ];
    }
}
