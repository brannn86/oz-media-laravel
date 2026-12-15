@php
    use App\Support\MonthlyReportFigures as F;
    /** @var \App\Models\MonthlyReport $report */
    $title = 'Laporan Bulanan '.$report->department->name.' — '.$report->monthLabel();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4; margin: 16mm; }
        * { box-sizing: border-box; }
        body { font: 11pt/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #111; max-width: 52rem; margin: 2rem auto; padding: 0 1rem; }
        h1 { font-size: 18pt; margin: 0 0 .25rem; }
        h2 { font-size: 12pt; margin: 1.5rem 0 .5rem; padding-bottom: .25rem; border-bottom: 1px solid #ccc; break-after: avoid; }
        .meta { color: #555; margin: 0; }
        .status { display: inline-block; padding: .1rem .5rem; border: 1px solid #999; border-radius: 1rem; font-size: 9pt; }
        .tiles { display: grid; grid-template-columns: repeat(4, 1fr); gap: .5rem; }
        .tile { border: 1px solid #ddd; border-radius: .5rem; padding: .5rem .75rem; }
        .tile b { display: block; font-size: 16pt; }
        .tile span { color: #555; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; font-size: 10pt; }
        th, td { text-align: left; padding: .3rem .4rem; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
        td.n, th.n { text-align: right; white-space: nowrap; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        .text { white-space: pre-line; }
        .muted { color: #777; }
        .toolbar { margin-bottom: 1.5rem; }
        .toolbar button { font: inherit; padding: .4rem .9rem; cursor: pointer; }
        section { break-inside: avoid; }
        @media print { .toolbar { display: none; } body { margin: 0; max-width: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
    </div>

    <h1>{{ $title }}</h1>
    <p class="meta">
        <span class="status">{{ $report->status->getLabel() }}</span>
        @if ($report->submitted_at)
            · Diajukan {{ $report->submitted_at->translatedFormat('d M Y') }} oleh {{ $report->submittedBy?->name ?? '—' }}
        @endif
        @if ($report->approved_at)
            · Disetujui {{ $report->approved_at->translatedFormat('d M Y') }} oleh {{ $report->approvedBy?->name ?? '—' }}
        @endif
        @unless ($report->figures)
            · <em>angka sementara, belum dibekukan</em>
        @endunless
    </p>

    <section>
        <h2>Produksi konten</h2>
        <div class="tiles">
            <div class="tile"><b>{{ F::number($figures['produced']) }}</b><span>diproduksi</span></div>
            <div class="tile"><b>{{ F::number($figures['published']) }}</b><span>dipublikasikan</span></div>
            <div class="tile"><b>{{ F::percent($figures['on_time']['percent']) }}</b><span>tepat waktu ({{ $figures['on_time']['count'] }}/{{ $figures['on_time']['total'] }})</span></div>
            <div class="tile"><b>{{ F::percent($figures['approval_sla']['percent']) }}</b><span>persetujuan sesuai SLA ({{ $figures['approval_sla']['count'] }}/{{ $figures['approval_sla']['total'] }})</span></div>
            @isset($figures['qc_pass'])
                <div class="tile"><b>{{ F::percent($figures['qc_pass']['percent']) }}</b><span>lolos QC tanpa perbaikan ({{ $figures['qc_pass']['count'] }}/{{ $figures['qc_pass']['total'] }})</span></div>
            @endisset
            @isset($figures['versions_per_production'])
                <div class="tile"><b>{{ F::decimal($figures['versions_per_production']['average']) }}</b><span>turunan per produksi ({{ $figures['versions_per_production']['versions'] }} materi dari {{ $figures['versions_per_production']['productions'] }} produksi)</span></div>
            @endisset
            @isset($figures['revised'])
                <div class="tile"><b>{{ F::percent($figures['revised']['percent']) }}</b><span>perlu revisi ({{ $figures['revised']['count'] }}/{{ $figures['revised']['total'] }})</span></div>
            @endisset
        </div>
        <div class="cols" style="margin-top: 1rem">
            @foreach (['by_platform' => 'Platform', 'by_pillar' => 'Pilar konten'] as $key => $label)
                <table>
                    <thead><tr><th>{{ $label }}</th><th class="n">Tayang</th></tr></thead>
                    <tbody>
                        @forelse ($figures[$key] as $name => $count)
                            <tr><td>{{ $name }}</td><td class="n">{{ $count }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="muted">Belum ada konten yang tayang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endforeach
        </div>
    </section>

    <section>
        <h2>Pertumbuhan audiens, reach, engagement & video</h2>
        @if ($figures['channels'])
            <table>
                <thead>
                    <tr>
                        <th>Akun</th><th class="n">Followers</th><th class="n">Tumbuh</th><th class="n">Reach</th>
                        <th class="n">Impressions</th><th class="n">Interaksi</th><th class="n">ER</th><th class="n">Views</th><th class="n">Tonton (mnt)</th><th class="n">Rata-rata tonton</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($figures['channels'] as $channel)
                        <tr>
                            <td>{{ $channel['channel'] }}@if ($channel['notes'])<br><span class="muted">{{ $channel['notes'] }}</span>@endif</td>
                            <td class="n">{{ F::number($channel['followers']) }}</td>
                            <td class="n">{{ $channel['growth'] === null ? '—' : ($channel['growth'] >= 0 ? '+' : '').F::number($channel['growth']) }}@isset($channel['growth_percent'])<br><span class="muted">{{ F::percent($channel['growth_percent']) }}</span>@endisset</td>
                            <td class="n">{{ F::number($channel['reach']) }}</td>
                            <td class="n">{{ F::number($channel['impressions']) }}</td>
                            <td class="n">{{ F::number($channel['engagement']) }}</td>
                            <td class="n">{{ F::percent($channel['engagement_rate']) }}</td>
                            <td class="n">{{ F::number($channel['views']) }}</td>
                            <td class="n">{{ F::number($channel['watch_time_minutes']) }}</td>
                            <td class="n">{{ isset($channel['average_watch_seconds']) ? $channel['average_watch_seconds'].' dtk' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted">ER (engagement rate) = interaksi ÷ reach. Tumbuh = (followers akhir − followers bulan lalu) ÷ followers bulan lalu. Rata-rata tonton = waktu tonton ÷ views. Rumus mengikuti SOP Tim Digital Bab 10-3.</p>
        @else
            <p class="muted">Metrik platform bulan ini belum diisi.</p>
        @endif
    </section>

    <section>
        <h2>Konten terbaik</h2>
        @forelse ($figures['top_contents'] as $i => $pick)
            <p><b>{{ $i + 1 }}. {{ $pick['title'] }}</b>
                @if ($pick['url'])<br><span class="muted">{{ $pick['url'] }}</span>@endif
                @if ($pick['reason'])<br><span class="text">{{ $pick['reason'] }}</span>@endif
            </p>
        @empty
            <p class="muted">Belum dipilih.</p>
        @endforelse
    </section>

    <section class="cols">
        <div>
            <h2>Leads</h2>
            <p><b>{{ F::number($report->leads_count) }}</b> inquiry / calon klien</p>
            @if ($report->leads_notes)<p class="text">{{ $report->leads_notes }}</p>@endif
        </div>
        <div>
            <h2>Kontribusi pendapatan</h2>
            <p><b>{{ $report->revenue === null ? '—' : 'Rp '.F::number($report->revenue) }}</b></p>
            @if ($report->revenue_notes)<p class="text">{{ $report->revenue_notes }}</p>@endif
        </div>
    </section>

    @foreach (App\Models\MonthlyReport::REQUIRED_TO_SUBMIT as $field => $label)
        <section>
            <h2>{{ $label }}</h2>
            <p class="text">{{ $report->{$field} ?: '—' }}</p>
        </section>
    @endforeach
</body>
</html>
