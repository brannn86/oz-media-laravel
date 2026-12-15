<?php

namespace App\Filament\Dashboard\Widgets;

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Models\ContentItem;
use App\Models\ContentStageLog;
use App\Models\Department;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * This week's output per platform against the SOP's starting targets (Bab 6-2), for the
 * weekly evaluation (Bab 10-2). Output = first time an item entered Publishing, as in the
 * monthly report, so a re-approval isn't counted twice. Targets are the Head's (Target & Kalender),
 * else the SOP's starting ones; a target can be per week or per month.
 */
class WeeklyOutput extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $heading = 'Output minggu ini';

    protected ?string $description = 'Konten yang tayang (masuk Publishing) dibanding target awal SOP Bab 6-2. Minggu dihitung Senin–Minggu.';

    protected function getStats(): array
    {
        $department = Department::current();
        $counts = self::counts($department);

        return collect(self::targets($department))
            ->map(function (array $target, string $platform) use ($counts): Stat {
                $platform = ContentPlatform::from($platform);
                $count = $counts[$platform->value];
                $per = $target['period'] === 'month' ? 'bulan' : 'minggu';
                $note = $platform === ContentPlatform::InstagramStory ? ' (SOP: 3–8 frame/hari) · dihitung per konten, bukan per frame' : '';

                return Stat::make($platform->getLabel(), $count.' / '.$target['min'].'–'.$target['max'])
                    ->description($per.' ini · target '.$target['min'].'–'.$target['max'].'/'.$per.$note)
                    ->color($count >= $target['min'] ? 'success' : 'warning');
            })
            ->all();
    }

    /**
     * The department's targets, for the platforms that have one.
     *
     * @return array<string, array{min: int, max: int, period: 'week'|'month'}>
     */
    public static function targets(Department $department): array
    {
        return collect(ContentPlatform::cases())
            ->mapWithKeys(fn (ContentPlatform $platform): array => [$platform->value => $department->platformTarget($platform)])
            ->filter()
            ->all();
    }

    /**
     * Items first published in the week (or month, per target) containing $day, per platform with a target.
     *
     * @return array<string, int>
     */
    public static function counts(Department $department, ?CarbonInterface $day = null): array
    {
        $day = CarbonImmutable::instance($day ?? now());
        $periods = [
            'week' => [$day->startOfWeek(CarbonInterface::MONDAY), $day->endOfWeek(CarbonInterface::SUNDAY)],
            'month' => [$day->startOfMonth(), $day->endOfMonth()],
        ];

        $firstPublished = ContentStageLog::query()
            ->where('to_stage', ContentStage::Publishing)
            ->groupBy('content_item_id')
            ->select('content_item_id')
            ->selectRaw('MIN(created_at) AS first_published_at');

        $items = ContentItem::query()
            ->where('department_id', $department->id)
            ->joinSub($firstPublished, 'first', 'first.content_item_id', '=', 'content_items.id')
            ->whereBetween('first.first_published_at', [min($periods['week'][0], $periods['month'][0]), max($periods['week'][1], $periods['month'][1])])
            ->withCasts(['first_published_at' => 'datetime'])
            ->get(['content_items.platforms', 'first.first_published_at']);

        return collect(self::targets($department))
            ->map(fn (array $target, string $platform): int => $items
                ->filter(fn (ContentItem $item): bool => in_array($platform, $item->platforms, true)
                    && $item->first_published_at->between(...$periods[$target['period']]))
                ->count())
            ->all();
    }
}
