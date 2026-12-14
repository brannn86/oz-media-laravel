<?php

namespace App\Filament\Dashboard\Resources\MonthlyReports;

use App\Enums\ContentStage;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\CreateMonthlyReport;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\EditMonthlyReport;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\ListMonthlyReports;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\ViewMonthlyReport;
use App\Filament\Dashboard\Support\ReportMonths;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\MonthlyReport;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The monthly report to management (PDF section 12). One per department and month.
 */
class MonthlyReportResource extends Resource
{
    protected static ?string $model = MonthlyReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'laporan bulanan';

    protected static ?string $pluralModelLabel = 'Laporan Bulanan';

    /**
     * @return Builder<MonthlyReport>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['department', 'submittedBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Periode')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('department_id')
                            ->label('Departemen')
                            ->relationship('department', 'name')
                            ->default(fn (): ?int => auth()->user()->departments()->value('departments.id')
                                ?? Department::query()->where('slug', Department::DIGITAL)->value('id'))
                            ->required()
                            ->disabledOn('edit')
                            ->live(),
                        Select::make('month')
                            ->label('Bulan')
                            ->options(ReportMonths::options())
                            ->default(ReportMonths::lastMonth())
                            ->required()
                            ->disabledOn('edit')
                            ->live()
                            // Not ->unique(): it compares the raw column, and a date column may hold a time too.
                            ->rule(fn (Get $get, ?MonthlyReport $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                $taken = MonthlyReport::query()
                                    ->where('department_id', $get('department_id'))
                                    ->whereDate('month', $value)
                                    ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                                    ->exists();

                                if ($taken) {
                                    $fail('Laporan untuk bulan ini sudah ada.');
                                }
                            }),
                    ]),
                Section::make('Angka bulan ini')
                    ->description('Dihitung otomatis dari konten dan metrik platform; dibekukan saat laporan diajukan.')
                    ->columnSpanFull()
                    ->hiddenOn('create')
                    ->schema([
                        View::make('filament.dashboard.monthly-report-figures')
                            ->viewData(fn (?MonthlyReport $record): array => ['figures' => $record?->currentFigures() ?? []]),
                    ]),
                Section::make('Narasi')
                    ->description('Wajib diisi sebelum diajukan: management ingin tahu kenapa, bukan hanya angka.')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('why_worked')->label('Kenapa berhasil?')->rows(4),
                        Textarea::make('why_not')->label('Kenapa belum berhasil?')->rows(4),
                        Textarea::make('next_month_plan')->label('Rencana bulan depan')->rows(4),
                    ]),
                Section::make('Konten terbaik')
                    ->description('Maksimal '.MonthlyReport::MAX_TOP_CONTENTS.' konten yang tayang bulan ini.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('top_contents')
                            ->hiddenLabel()
                            ->schema([
                                Select::make('content_item_id')
                                    ->label('Konten')
                                    ->options(fn (Get $get): array => self::publishedOptions($get('../../department_id'), $get('../../month')))
                                    ->searchable()
                                    ->required(),
                                Textarea::make('reason')->label('Kenapa terbaik?')->rows(2),
                            ])
                            ->columns(2)
                            ->maxItems(MonthlyReport::MAX_TOP_CONTENTS)
                            ->defaultItems(0)
                            ->addActionLabel('Tambah konten'),
                    ]),
                Section::make('Leads')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('leads_count')->label('Jumlah leads')->integer()->minValue(0)
                            ->helperText('Inquiry / calon klien dari kanal digital.'),
                        Textarea::make('leads_notes')->label('Catatan leads')->rows(2),
                    ]),
                Section::make('Kontribusi pendapatan')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('revenue')->label('Pendapatan dari kampanye digital')->integer()->minValue(0)->prefix('Rp'),
                        Textarea::make('revenue_notes')->label('Catatan pendapatan')->rows(2),
                    ]),
            ]);
    }

    /**
     * Items that first went to Publishing in that month.
     *
     * @return array<int, string>
     */
    public static function publishedOptions(mixed $departmentId, mixed $month): array
    {
        if (! $departmentId || ! $month) {
            return [];
        }

        $month = CarbonImmutable::parse(substr((string) $month, 0, 10));

        return ContentItem::query()
            ->where('department_id', $departmentId)
            ->whereHas('stageLogs', fn (Builder $logs) => $logs
                ->where('to_stage', ContentStage::Publishing)
                ->whereBetween('created_at', [$month->startOfMonth(), $month->endOfMonth()]))
            ->orderBy('title')
            ->pluck('title', 'id')
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('month', 'desc')
            ->columns([
                TextColumn::make('month')->label('Bulan')->date('F Y')->sortable(),
                TextColumn::make('department.name')->label('Departemen'),
                TextColumn::make('status')->badge(),
                TextColumn::make('submittedBy.name')->label('Diajukan oleh')->placeholder('—'),
                TextColumn::make('submitted_at')->label('Diajukan')->dateTime('d M Y H:i')->placeholder('—'),
            ])
            ->recordActions([
                MonthlyReportActions::print(),
                EditAction::make(),
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMonthlyReports::route('/'),
            'create' => CreateMonthlyReport::route('/create'),
            'view' => ViewMonthlyReport::route('/{record}'),
            'edit' => EditMonthlyReport::route('/{record}/edit'),
        ];
    }
}
