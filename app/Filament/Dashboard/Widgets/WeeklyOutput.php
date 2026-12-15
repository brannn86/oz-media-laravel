<?php

namespace App\Filament\Dashboard\Widgets;

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Models\ContentItem;
use App\Models\ContentStageLog;
use Carbon\CarbonInterface;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * This week's output per platform against the SOP's starting targets (Bab 6-2), for the
 * weekly evaluation (Bab 10-2). Output = first time an item entered Publishing, as in the
 * monthly report, so a re-approval isn't counted twice. YouTube long-form counts per month.
 */
class WeeklyOutput extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $heading = 'Output minggu ini';

    protected ?string $description = 'Konten yang tayang (masuk Publishing) dibanding target awal SOP Bab 6-2. Minggu dihitung Senin–Minggu.';

    protected function getStats(): array
    {
        $counts = self::counts();

        return collect(self::targeted())
            ->map(function (ContentPlatform $platform) use ($counts): Stat {
                $target = $platform->target();
                $count = $counts[$platform->value];
                $note = $platform === ContentPlatform::InstagramStory ? ' · dihitung per konten, bukan per frame' : '';

                return Stat::make($platform->getLabel(), $count.' / '.$target['min'].'–'.$target['max'])
                    ->description(($target['period'] === 'month' ? 'bulan ini' : 'minggu ini').' · target '.$target['sop'].$note)
                    ->color($count >= $target['min'] ? 'success' : 'warning');
            })
            ->all();
    }

    /**
     * Platforms the SOP sets a target for.
     *
     * @return list<ContentPlatform>
     */
    private static function targeted(): array
    {
        return array_values(array_filter(ContentPlatform::cases(), fn (ContentPlatform $platform): bool => $platform->target() !== null));
    }

    /**
     * Items first published in the current period, per platform value.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        $since = [
            'week' => now()->startOfWeek(CarbonInterface::MONDAY),
            'month' => now()->startOfMonth(),
        ];

        $firstPublished = ContentStageLog::query()
            ->where('to_stage', ContentStage::Publishing)
            ->groupBy('content_item_id')
            ->select('content_item_id')
            ->selectRaw('MIN(created_at) AS first_published_at');

        $items = ContentItem::query()
            ->joinSub($firstPublished, 'first', 'first.content_item_id', '=', 'content_items.id')
            ->where('first.first_published_at', '>=', min($since))
            ->withCasts(['first_published_at' => 'datetime'])
            ->get(['content_items.platforms', 'first.first_published_at']);

        return collect(self::targeted())
            ->mapWithKeys(fn (ContentPlatform $platform): array => [
                $platform->value => $items->filter(fn (ContentItem $item): bool => in_array($platform->value, $item->platforms, true)
                    && $item->first_published_at->gte($since[$platform->target()['period']]))->count(),
            ])
            ->all();
    }
}
