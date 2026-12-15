<?php

namespace App\Filament\Dashboard\Pages;

use App\Enums\ContentStage;
use App\Models\ContentItem;
use App\Models\Department;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The content calendar (SOP Tim Digital Bab 3-1) as a week, Monday to Sunday, by publish time,
 * with each day's editorial theme ("Contoh Kalender Konten Mingguan", set on Target & Kalender).
 */
class ContentCalendar extends Page
{
    protected string $view = 'filament.dashboard.pages.content-calendar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Kalender Konten';

    protected static ?string $title = 'Kalender Konten';

    protected static ?string $slug = 'kalender';

    protected static ?int $navigationSort = 0;

    /** Any day of the week shown, Y-m-d; empty = this week. */
    #[Url(as: 'minggu')]
    public ?string $week = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', ContentItem::class);
    }

    public function weekStart(): CarbonImmutable
    {
        $day = rescue(fn () => CarbonImmutable::parse((string) $this->week), null, false) ?? CarbonImmutable::now();

        return $day->startOfWeek(CarbonInterface::MONDAY);
    }

    public function previousWeek(): void
    {
        $this->week = $this->weekStart()->subWeek()->toDateString();
    }

    public function nextWeek(): void
    {
        $this->week = $this->weekStart()->addWeek()->toDateString();
    }

    public function thisWeek(): void
    {
        $this->week = null;
    }

    /**
     * Each day of the week with its theme and the items to publish that day.
     *
     * @return Collection<int, array{date: CarbonImmutable, theme: array{title: string, description: string}, items: Collection<int, ContentItem>}>
     */
    #[Computed]
    public function days(): Collection
    {
        $start = $this->weekStart();
        $themes = Department::current()->dayThemes();

        $items = ContentItem::query()
            ->visibleTo(auth()->user())
            ->whereBetween('publish_at', [$start, $start->endOfWeek(CarbonInterface::SUNDAY)])
            ->with('pic')
            ->orderBy('publish_at')
            ->get()
            ->groupBy(fn (ContentItem $item): int => $item->publish_at->dayOfWeekIso);

        return collect(range(1, 7))->mapWithKeys(fn (int $day): array => [$day => [
            'date' => $start->addDays($day - 1),
            'theme' => $themes[$day],
            'items' => $items->get($day, collect()),
        ]]);
    }

    /**
     * Due this week but without a publish time yet: the calendar needs one (SOP Bab 3-1).
     *
     * @return Collection<int, ContentItem>
     */
    #[Computed]
    public function unscheduled(): Collection
    {
        $start = $this->weekStart();

        return ContentItem::query()
            ->visibleTo(auth()->user())
            ->whereNull('publish_at')
            ->whereBetween('deadline', [$start, $start->endOfWeek(CarbonInterface::SUNDAY)])
            ->where('stage', '!=', ContentStage::Evaluation)
            ->with('pic')
            ->orderBy('deadline')
            ->get();
    }
}
