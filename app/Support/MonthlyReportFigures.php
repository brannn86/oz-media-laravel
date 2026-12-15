<?php

namespace App\Support;

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Enums\MetricChannel;
use App\Models\ContentItem;
use App\Models\ContentStageLog;
use App\Models\PlatformMetric;
use App\Models\Production;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The numbers of a monthly report (PDF section 12), worked out from the stage log
 * and the platform figures. Plain arrays with labels, so a submitted report can
 * keep them as they were (MonthlyReport::$figures).
 *
 * - Diproduksi: items that entered Approval for the first time this month.
 * - Dipublikasikan: items that entered Publishing for the first time this month.
 * - Tepat waktu: of those, published on or before their deadline.
 * - SLA persetujuan: approvals this month that came within the type's SLA (types decided by urgency don't count).
 * - Lolos QC tanpa perbaikan: of the produced, never sent back with Minta Perbaikan (Production SOP 12-4, target ≥ 95%).
 * - Turunan per produksi: productions held this month (scheduled, else created), and their versions that
 *   reached Approval, i.e. were actually made (Production SOP 12-4, target ≥ 5).
 * - Perlu revisi: of the published, sent back with Minta Revisi at least once (Production SOP 12-4, target ≤ 10%).
 * - Channels: follower growth (end − start) ÷ start, ER per reach and average watch time, per SOP Tim Digital Bab 10-3.
 */
final class MonthlyReportFigures
{
    /**
     * @return array<string, mixed>
     */
    public static function for(int $departmentId, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $inMonth = fn (ContentStageLog $log): bool => $log->created_at->between($start, $end);

        // shortcut: loads the department's whole log up to the month's end; fine for a few thousand items, aggregate in SQL beyond that.
        $logsByItem = ContentStageLog::query()
            ->whereHas('contentItem', fn ($query) => $query->where('department_id', $departmentId))
            ->where('created_at', '<=', $end)
            ->with('contentItem')
            ->orderBy('id')
            ->get()
            ->groupBy('content_item_id');

        $produced = 0;
        $published = collect();
        $onTime = 0;
        $revised = 0;
        $qcClean = 0;
        $slaTotal = 0;
        $slaMet = 0;

        foreach ($logsByItem as $logs) {
            /** @var Collection<int, ContentStageLog> $logs */
            $item = $logs->first()->contentItem;

            $firstApproval = $logs->first(fn (ContentStageLog $log): bool => $log->to_stage === ContentStage::Approval);
            if ($firstApproval && $inMonth($firstApproval)) {
                $produced++;
                $qcClean += $logs->contains(fn (ContentStageLog $log): bool => $log->id < $firstApproval->id
                    && str_starts_with((string) $log->note, ContentItem::QC_FIX_NOTE)) ? 0 : 1;
            }

            $firstPublishing = $logs->first(fn (ContentStageLog $log): bool => $log->to_stage === ContentStage::Publishing);
            if ($firstPublishing && $inMonth($firstPublishing)) {
                $published->push($item);
                $onTime += $firstPublishing->created_at->lte($item->deadline) ? 1 : 0;
                $revised += $logs->contains(fn (ContentStageLog $log): bool => $log->id < $firstPublishing->id
                    && str_starts_with((string) $log->note, ContentItem::REVISION_NOTE)) ? 1 : 0;
            }

            $minutes = $item->content_type->slaMinutes();
            $requestedAt = null;

            foreach ($logs as $log) {
                if ($log->to_stage === ContentStage::Approval) {
                    $requestedAt = $log->created_at;
                } elseif ($log->from_stage === ContentStage::Approval && $log->to_stage === ContentStage::Publishing
                    && $requestedAt && $minutes !== null && $inMonth($log)) {
                    $slaTotal++;
                    $slaMet += $log->created_at->lte(WorkingHours::addMinutes($requestedAt, $minutes)) ? 1 : 0;
                }
            }
        }

        return [
            'month' => $start->format('Y-m'),
            'produced' => $produced,
            'published' => $published->count(),
            'by_platform' => self::countBy($published->flatMap(fn (ContentItem $item): array => $item->platforms),
                fn (string $platform): string => ContentPlatform::tryFrom($platform)?->getLabel() ?? $platform),
            'by_pillar' => self::countBy($published->map(fn (ContentItem $item): string => $item->pillar->getLabel())),
            'on_time' => self::ratio($onTime, $published->count()),
            'approval_sla' => self::ratio($slaMet, $slaTotal),
            'qc_pass' => self::ratio($qcClean, $produced),
            'revised' => self::ratio($revised, $published->count()),
            'versions_per_production' => self::versionsPerProduction($departmentId, $start, $end),
            'channels' => self::channels($start),
        ];
    }

    /** 12.300 (Indonesian grouping), or a dash when unknown. */
    public static function number(int|float|null $value): string
    {
        return $value === null ? '—' : number_format($value, 0, ',', '.');
    }

    /** 5,3, or a dash when there was nothing to count. */
    public static function decimal(?float $value): string
    {
        return $value === null ? '—' : number_format($value, 1, ',', '.');
    }

    /** 87,5%, or a dash when there was nothing to count. */
    public static function percent(?float $value): string
    {
        return $value === null ? '—' : str_replace('.', ',', (string) $value).'%';
    }

    /**
     * @return array{productions: int, versions: int, average: float|null}
     */
    private static function versionsPerProduction(int $departmentId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $productions = Production::query()
            ->where('department_id', $departmentId)
            ->where(fn (Builder $query) => $query
                ->whereBetween('scheduled_at', [$start, $end])
                ->orWhere(fn (Builder $query) => $query->whereNull('scheduled_at')->whereBetween('created_at', [$start, $end])))
            ->withCount(['versions' => fn (Builder $query) => $query->whereNotNull('approval_requested_at')])
            ->get();

        $versions = (int) $productions->sum('versions_count');

        return [
            'productions' => $productions->count(),
            'versions' => $versions,
            'average' => $productions->isNotEmpty() ? round($versions / $productions->count(), 1) : null,
        ];
    }

    /**
     * Each account's figures, with follower growth against the month before.
     *
     * @return list<array<string, mixed>>
     */
    private static function channels(CarbonImmutable $month): array
    {
        $current = PlatformMetric::query()->whereDate('month', $month)->get()->keyBy(fn (PlatformMetric $m) => $m->channel->value);
        $previous = PlatformMetric::query()->whereDate('month', $month->subMonth())->get()->keyBy(fn (PlatformMetric $m) => $m->channel->value);

        return collect(MetricChannel::cases())
            ->filter(fn (MetricChannel $channel): bool => $current->has($channel->value))
            ->map(function (MetricChannel $channel) use ($current, $previous): array {
                $metric = $current[$channel->value];
                $before = $previous[$channel->value]->followers ?? null;
                $growth = $metric->followers !== null && $before !== null ? $metric->followers - $before : null;

                return [
                    'channel' => $channel->getLabel(),
                    'followers' => $metric->followers,
                    'growth' => $growth,
                    'growth_percent' => $growth !== null && $before ? round($growth / $before * 100, 1) : null,
                    'reach' => $metric->reach,
                    'impressions' => $metric->impressions,
                    'engagement' => $metric->engagement,
                    'engagement_rate' => $metric->engagementRate(),
                    'views' => $metric->views,
                    'watch_time_minutes' => $metric->watch_time_minutes,
                    'average_watch_seconds' => $metric->averageWatchSeconds(),
                    'notes' => $metric->notes,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, string>  $values
     * @return array<string, int>
     */
    private static function countBy(Collection $values, ?callable $label = null): array
    {
        return $values->countBy($label ?? fn (string $value): string => $value)->sortDesc()->all();
    }

    /**
     * @return array{count: int, total: int, percent: float|null}
     */
    private static function ratio(int $count, int $total): array
    {
        return ['count' => $count, 'total' => $total, 'percent' => $total ? round($count / $total * 100, 1) : null];
    }
}
