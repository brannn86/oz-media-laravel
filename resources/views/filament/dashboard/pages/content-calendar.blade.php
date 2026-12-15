@php
    use App\Enums\ContentPlatform;
    use App\Filament\Dashboard\Pages\TargetSettings;
    use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
    $start = $this->weekStart();
@endphp

{{-- Built from Filament's own components, like the board, so no theme rebuild is needed. --}}
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-2">
        <x-filament::button color="gray" icon="heroicon-m-chevron-left" wire:click="previousWeek">Sebelumnya</x-filament::button>
        <x-filament::button color="gray" wire:click="thisWeek">Minggu ini</x-filament::button>
        <x-filament::button color="gray" icon="heroicon-m-chevron-right" icon-position="after" wire:click="nextWeek">Berikutnya</x-filament::button>
        <span class="text-sm font-medium" style="margin-left: .5rem">
            {{ $start->translatedFormat('d M') }} – {{ $start->addDays(6)->translatedFormat('d M Y') }}
        </span>
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400">
        Konten disusun menurut jadwal tayang. Tema harian adalah tema editorial; konten sponsor, berita penting, dan momen aktual tetap bisa masuk.
        @if (TargetSettings::canAccess())
            Tema diatur di <x-filament::link :href="TargetSettings::getUrl()">Target &amp; Kalender</x-filament::link>.
        @endif
    </p>

    <div class="flex items-start gap-3 pb-4" style="overflow-x: auto">
        @foreach ($this->days as $day)
            <div wire:key="day-{{ $day['date']->toDateString() }}" style="width: 14rem; flex-shrink: 0">
                <x-filament::section compact :secondary="! $day['date']->isToday()" :heading="$day['date']->translatedFormat('l, d M')" :description="$day['theme']['title'] ?: $day['theme']['description']">
                    <x-slot name="afterHeader">
                        <x-filament::badge :color="$day['items']->isEmpty() ? 'gray' : 'primary'">{{ $day['items']->count() }}</x-filament::badge>
                    </x-slot>

                    <div class="flex flex-col gap-2" style="min-height: 3rem">
                        @if ($day['theme']['title'] && $day['theme']['description'])
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $day['theme']['description'] }}</p>
                        @endif

                        @foreach ($day['items'] as $item)
                            <x-filament::section compact wire:key="item-{{ $item->id }}">
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $item->publish_at->format('H:i') }} · {{ $item->pic->name }}</p>
                                <x-filament::link :href="ContentItemResource::getUrl('edit', ['record' => $item])" color="gray" weight="medium">{{ $item->title }}</x-filament::link>
                                <div class="mt-2 flex flex-wrap gap-1">
                                    <x-filament::badge :color="$item->stage->getColor()" size="sm">{{ $item->stage->getLabel() }}</x-filament::badge>
                                    @foreach ($item->platforms as $platform)
                                        <x-filament::badge color="gray" size="sm">{{ ContentPlatform::tryFrom($platform)?->getLabel() ?? $platform }}</x-filament::badge>
                                    @endforeach
                                </div>
                            </x-filament::section>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>
        @endforeach
    </div>

    @if ($this->unscheduled->isNotEmpty())
        <x-filament::section compact heading="Belum ada jadwal tayang" description="Deadline minggu ini, tetapi jadwal tayangnya belum diisi. Content Calendar wajib memuat tanggal dan waktu publikasi (SOP Bab 3-1).">
            <ul class="flex flex-col gap-1 text-sm">
                @foreach ($this->unscheduled as $item)
                    <li wire:key="unscheduled-{{ $item->id }}">
                        <x-filament::link :href="ContentItemResource::getUrl('edit', ['record' => $item])" color="gray">{{ $item->title }}</x-filament::link>
                        <span class="text-gray-500 dark:text-gray-400">· {{ $item->pic->name }} · deadline {{ $item->deadline->translatedFormat('l, d M H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
