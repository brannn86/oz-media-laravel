@php
    use App\Support\MonthlyReportFigures as F;
    $tiles = [
        'Konten diproduksi' => F::number($figures['produced'] ?? 0),
        'Konten dipublikasikan' => F::number($figures['published'] ?? 0),
        'Tepat waktu' => F::percent($figures['on_time']['percent'] ?? null),
        'Persetujuan sesuai SLA' => F::percent($figures['approval_sla']['percent'] ?? null),
        'Lolos QC tanpa perbaikan' => F::percent($figures['qc_pass']['percent'] ?? null),
        'Turunan per produksi' => F::decimal($figures['versions_per_production']['average'] ?? null),
        'Perlu revisi' => F::percent($figures['revised']['percent'] ?? null),
    ];
@endphp

{{-- Filament components plus inline layout, so it renders without a theme rebuild. --}}
<div style="display: grid; gap: 1rem">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: 0.75rem">
        @foreach ($tiles as $label => $value)
            <x-filament::section compact>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    @foreach (['by_platform' => 'Per platform', 'by_pillar' => 'Per pilar'] as $key => $label)
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="font-medium">{{ $label }}:</span>
            @forelse ($figures[$key] ?? [] as $name => $count)
                <x-filament::badge color="gray">{{ $name }}: {{ $count }}</x-filament::badge>
            @empty
                <span class="text-gray-500">belum ada yang tayang</span>
            @endforelse
        </div>
    @endforeach

    <div class="text-sm">
        <span class="font-medium">Metrik platform:</span>
        @forelse ($figures['channels'] ?? [] as $channel)
            <p>
                {{ $channel['channel'] }}: followers {{ F::number($channel['followers']) }}
                ({{ $channel['growth'] === null ? '—' : ($channel['growth'] >= 0 ? '+' : '').F::number($channel['growth']) }}{{ isset($channel['growth_percent']) ? ', '.F::percent($channel['growth_percent']) : '' }}),
                reach {{ F::number($channel['reach']) }},
                engagement rate {{ F::percent($channel['engagement_rate']) }},
                views {{ F::number($channel['views']) }}{{ isset($channel['average_watch_seconds']) ? ', rata-rata tonton '.$channel['average_watch_seconds'].' detik' : '' }}
            </p>
        @empty
            <span class="text-gray-500">belum diisi untuk bulan ini (menu Metrik Platform).</span>
        @endforelse
    </div>
</div>
