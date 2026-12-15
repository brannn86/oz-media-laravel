<?php

namespace App\Filament\Dashboard\Pages;

use App\Enums\ContentPlatform;
use App\Models\Department;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

/**
 * The Head sets the team's output targets and the weekly editorial themes (SOP Tim Digital Bab 2-1:
 * "menyusun target dan KPI tim", "menyetujui kalender editorial"). Starts from the SOP's values.
 *
 * @property-read Schema $form
 */
class TargetSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Target & Kalender';

    protected static ?string $title = 'Target & Kalender';

    protected static ?string $slug = 'target';

    protected static ?int $navigationSort = 90;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public Department $department;

    public static function canAccess(): bool
    {
        return auth()->user()->can('Manage:Target');
    }

    public function mount(): void
    {
        $this->department = Department::current();
        $this->form->fill($this->current($this->department));
    }

    public function getSubheading(): string
    {
        return 'Departemen '.$this->department->name.'. Angka awal mengikuti SOP; target OZ ditetapkan pada akhir bulan ke-3 dari data baseline (SOP Tim Digital Bab 10-3). Utamakan kualitas: jangan memaksakan volume kalau kualitas turun.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Target output per platform')
                    ->description('Dipakai widget "Output minggu ini". Kosongkan minimum kalau platform tidak punya target. Instagram Story di SOP: 3–8 frame/hari; dashboard menghitung per konten.')
                    ->schema(collect(ContentPlatform::cases())->map(fn (ContentPlatform $platform): Grid => Grid::make(4)->schema([
                        TextInput::make("targets.{$platform->value}.label")->label('Platform')->default($platform->getLabel())->disabled()->dehydrated(false),
                        TextInput::make("targets.{$platform->value}.min")->label('Minimum')->integer()->minValue(0),
                        TextInput::make("targets.{$platform->value}.max")->label('Maksimum')->integer()->minValue(0)
                            // Only against a minimum that is set: an empty minimum means "no target".
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $platform): void {
                                $min = $get("targets.{$platform->value}.min");
                                if (filled($value) && filled($min) && (int) $value < (int) $min) {
                                    $fail('Maksimum tidak boleh kurang dari minimum.');
                                }
                            }),
                        Select::make("targets.{$platform->value}.period")->label('Per')->options(['week' => 'minggu', 'month' => 'bulan'])->default('week')->selectablePlaceholder(false),
                    ]))->all()),
                Section::make('Turunan per produksi')
                    ->description('Rata-rata materi dari satu produksi (SOP Tim Produksi Bab 12-4, acuan awal ≥ 5).')
                    ->schema([
                        TextInput::make('versions_target')->label('Target minimal')->integer()->minValue(1)->required(),
                    ]),
                Section::make('Tema harian')
                    ->description('Tema editorial di Kalender Konten. Bukan berarti setiap hari hanya boleh satu jenis konten; konten sponsor, berita penting, dan momen aktual tetap bisa masuk.')
                    ->schema(collect(Department::DAY_THEMES)->map(fn (array $theme, int $day): Grid => Grid::make(3)->schema([
                        TextInput::make("day_themes.{$day}.title")->label(self::dayName($day))->maxLength(60),
                        TextInput::make("day_themes.{$day}.description")->label('Isi')->maxLength(255)->columnSpan(2),
                    ]))->all()),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Simpan')->submit('save'),
                    ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')
                ->label('Kembalikan ke angka SOP')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Target, turunan per produksi, dan tema harian kembali ke angka awal SOP.')
                ->action(function (): void {
                    $this->department->update(['settings' => null]);
                    $this->form->fill($this->current($this->department));
                    Notification::make()->success()->title('Kembali ke angka awal SOP')->send();
                }),
        ];
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $this->department->update(['settings' => [
            'targets' => collect($state['targets'])
                ->map(fn (array $target): ?array => filled($target['min'] ?? null)
                    ? ['min' => (int) $target['min'], 'max' => (int) ($target['max'] ?? $target['min']), 'period' => $target['period'] ?? 'week']
                    : null)
                ->all(),
            'versions_target' => (int) $state['versions_target'],
            'day_themes' => $state['day_themes'],
            'updated_by' => auth()->id(),
            'updated_at' => now()->toIso8601String(),
        ]]);

        Notification::make()->success()->title('Target dan kalender disimpan')->send();
    }

    public static function dayName(int $day): string
    {
        return now()->startOfWeek()->addDays($day - 1)->locale('id')->dayName;
    }

    /**
     * @return array<string, mixed>
     */
    private function current(Department $department): array
    {
        return [
            'targets' => collect(ContentPlatform::cases())
                ->mapWithKeys(fn (ContentPlatform $platform): array => [$platform->value => [
                    'label' => $platform->getLabel(),
                    ...($department->platformTarget($platform) ?? ['min' => null, 'max' => null, 'period' => 'week']),
                ]])
                ->all(),
            'versions_target' => $department->versionsTarget(),
            'day_themes' => $department->dayThemes(),
        ];
    }
}
