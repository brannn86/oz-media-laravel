<?php

namespace App\Filament\Dashboard\Resources\PlatformMetrics;

use App\Enums\MetricChannel;
use App\Filament\Dashboard\Resources\PlatformMetrics\Pages\ManagePlatformMetrics;
use App\Filament\Dashboard\Support\ReportMonths;
use App\Models\PlatformMetric;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Each account's monthly figures, copied by the analyst from the platforms' insights.
 */
class PlatformMetricResource extends Resource
{
    protected static ?string $model = PlatformMetric::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'metrik platform';

    protected static ?string $pluralModelLabel = 'Metrik Platform';

    public static function form(Schema $schema): Schema
    {
        $number = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->integer()->minValue(0);

        return $schema
            ->columns(2)
            ->components([
                Select::make('month')
                    ->label('Bulan')
                    ->options(ReportMonths::options())
                    ->default(ReportMonths::lastMonth())
                    ->required(),
                Select::make('channel')
                    ->label('Akun')
                    ->options(MetricChannel::class)
                    ->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where(fn ($query) => $query->whereDate('month', $get('month'))))
                    ->validationMessages(['unique' => 'Angka akun ini untuk bulan itu sudah ada; ubah yang lama.']),
                $number('followers', 'Followers / subscribers (akhir bulan)'),
                $number('reach', 'Reach'),
                $number('impressions', 'Impressions'),
                $number('engagement', 'Interaksi')->helperText('Like, komentar, share, save.'),
                $number('views', 'Views'),
                $number('watch_time_minutes', 'Waktu tonton (menit)'),
                Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $number = fn (string $name, string $label): TextColumn => TextColumn::make($name)->label($label)->numeric(locale: 'id')->placeholder('—');

        return $table
            ->defaultSort('month', 'desc')
            ->columns([
                TextColumn::make('month')->label('Bulan')->date('F Y')->sortable(),
                TextColumn::make('channel')->label('Akun'),
                $number('followers', 'Followers'),
                $number('reach', 'Reach'),
                $number('engagement', 'Interaksi'),
                TextColumn::make('engagement_rate')
                    ->label('Engagement rate')
                    ->state(fn (PlatformMetric $record): ?string => $record->engagementRate() !== null ? number_format($record->engagementRate(), 2, ',', '.').'%' : null)
                    ->placeholder('—'),
                $number('views', 'Views'),
            ])
            ->filters([
                SelectFilter::make('month')->label('Bulan')->options(ReportMonths::options()),
                SelectFilter::make('channel')->label('Akun')->options(MetricChannel::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePlatformMetrics::route('/'),
        ];
    }
}
