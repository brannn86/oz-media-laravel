<?php

namespace App\Filament\Dashboard\Resources\ContentItems\Schemas;

use App\Enums\ContentPillar;
use App\Enums\ContentPlatform;
use App\Enums\ContentType;
use App\Enums\DashboardRole;
use App\Enums\MediaType;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * The SOP's minimum calendar fields (Bab 3-1). Who does and approves the work
 * is set by people with Update permission; a PIC fills in the rest.
 */
class ContentItemForm
{
    public static function configure(Schema $schema): Schema
    {
        $isManager = fn (): bool => auth()->user()->can('Update:ContentItem');

        return $schema
            ->columns(3)
            ->components([
                Section::make('Konten')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Tema / judul')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('objective')
                            ->label('Tujuan')
                            ->rows(2)
                            ->columnSpanFull(),
                        Select::make('pillar')
                            ->label('Pilar konten')
                            ->options(ContentPillar::class)
                            ->required(),
                        TextInput::make('format')
                            ->placeholder('Reels, carousel, video panjang, artikel ...')
                            ->required()
                            ->maxLength(100),
                        Select::make('media_type')
                            ->label('Jenis materi')
                            ->helperText('Video: brief minimal 7 hari kerja sebelum tayang; desain: 3 (SOP Bab 4).')
                            ->options(MediaType::class)
                            ->required(),
                        CheckboxList::make('platforms')
                            ->label('Platform')
                            ->options(ContentPlatform::class)
                            ->columns(3)
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('target_audience')
                            ->label('Target audiens')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('caption')
                            ->label('Caption / copy')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
                Section::make('PIC & jadwal')
                    ->columnSpan(1)
                    ->schema([
                        Select::make('content_type')
                            ->label('Jenis konten')
                            ->helperText('Menentukan siapa yang menyetujui dan batas waktunya.')
                            ->options(ContentType::class)
                            ->default(ContentType::Rutin)
                            ->required()
                            ->live()
                            ->disabled(fn (): bool => ! $isManager()),
                        Select::make('pic_id')
                            ->label('PIC')
                            ->options(fn (): array => self::staff()->pluck('name', 'id')->all())
                            ->default(fn (): int => auth()->id())
                            ->searchable()
                            ->required()
                            ->disabled(fn (): bool => ! $isManager()),
                        Select::make('approver_id')
                            ->label('Approver')
                            ->helperText('Hanya yang berhak menyetujui jenis konten ini.')
                            ->options(fn (Get $get): array => self::approvers($get('content_type')))
                            ->searchable()
                            ->required()
                            ->disabled(fn (): bool => ! $isManager()),
                        DateTimePicker::make('deadline')
                            ->seconds(false)
                            ->required()
                            ->disabled(fn (): bool => ! $isManager()),
                        DateTimePicker::make('publish_at')
                            ->label('Jadwal tayang')
                            ->seconds(false),
                        Select::make('department_id')
                            ->label('Departemen')
                            ->relationship('department', 'name')
                            ->default(fn (): ?int => auth()->user()->departments()->value('departments.id')
                                ?? Department::query()->where('slug', Department::DIGITAL)->value('id'))
                            ->required()
                            ->disabled(fn (): bool => ! $isManager()),
                    ]),
                Section::make('Brief komersial (Marketing & Sales)')
                    ->description('SOP Bab 3-4: konten komersial wajib punya brief resmi dari Marketing & Sales. Field bertanda * wajib sebelum konten lewat tahap Content Brief.')
                    ->columnSpan(2)
                    ->columns(2)
                    ->visible(fn (Get $get): bool => self::isCommercial($get('content_type')))
                    ->schema([
                        ...collect(ContentItem::COMMERCIAL_BRIEF)->map(fn (string $label, string $key) => in_array($key, ['objective', 'key_message', 'deliverables', 'client_requirements'], true)
                            ? Textarea::make("commercial_brief.{$key}")->label($label)->markAsRequired()->rows(2)->disabled(fn (): bool => ! $isManager())
                            : TextInput::make("commercial_brief.{$key}")->label($label)->markAsRequired()->maxLength(255)->disabled(fn (): bool => ! $isManager()))->values()->all(),
                        TextInput::make('commercial_brief.usage_rights')->label('Hak penggunaan konten')->maxLength(255)->disabled(fn (): bool => ! $isManager()),
                        TextInput::make('commercial_brief.result_targets')->label('Target hasil dan laporan yang dijanjikan')->maxLength(255)->disabled(fn (): bool => ! $isManager()),
                        TextInput::make('commercial_brief.brief_url')->label('Link dokumen brief')->url()->maxLength(255)->columnSpanFull()->disabled(fn (): bool => ! $isManager()),
                    ]),
                Section::make('Arsip & tautan')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('drive_url')
                            ->label('Link Google Drive')
                            ->helperText('Wajib sebelum Approval: file final ada di arsip kantor, bukan hanya di HP.')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('published_url')
                            ->label('Link postingan')
                            ->url()
                            ->maxLength(255),
                    ]),
                Section::make('Terkait')
                    ->columnSpan(1)
                    ->collapsible()
                    ->schema([
                        Select::make('production_id')
                            ->label('Produksi')
                            ->helperText('Kalau konten ini turunan dari satu produksi (wawancara, event, momen studio).')
                            ->relationship('production', 'title')
                            ->searchable()
                            ->preload()
                            ->disabled(fn (): bool => ! $isManager())
                            ->hidden(fn ($livewire): bool => $livewire instanceof RelationManager),
                        Select::make('program_id')->label('Program')->relationship('program', 'title')->searchable()->preload(),
                        Select::make('announcer_id')->label('Penyiar')->relationship('announcer', 'name')->searchable()->preload(),
                        Select::make('event_id')->label('Event')->relationship('event', 'title')->searchable(),
                    ]),
            ]);
    }

    public static function isCommercial(ContentType|string|null $type): bool
    {
        return ($type instanceof ContentType ? $type : ContentType::tryFrom((string) $type)) === ContentType::Komersial;
    }

    /**
     * Everyone who can sign in to the dashboard (company mailbox and a dashboard role).
     *
     * @return Builder<User>
     */
    public static function staff()
    {
        return User::query()
            ->where('email', 'like', '%@'.DashboardRole::EMAIL_DOMAIN)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', DashboardRole::values()))
            ->orderBy('name');
    }

    /**
     * @return array<int, string>
     */
    public static function approvers(ContentType|string|null $type): array
    {
        $type = $type instanceof ContentType ? $type : ContentType::tryFrom((string) $type);

        if (! $type) {
            return [];
        }

        return User::permission($type->permission())
            ->where('email', 'like', '%@'.DashboardRole::EMAIL_DOMAIN)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
