import { t } from '@/lib/i18n';
import { ArrowDown, ArrowUp, Minus } from 'lucide-react';
import { SongCoverTile } from '@/components/player/song-cover';
import { formatDate, formatShortDate } from '@/lib/wib';
import type { ChartEntry, WeeklyChart } from '@/types';

/** "21 Dec – 27 December 2026" */
export function chartWeek(chart: WeeklyChart): string {
    return `${formatShortDate(chart.from)} – ${formatDate(chart.to)}`;
}

/** The week's most played songs, number one first. */
export function SongChart({ entries }: { entries: ChartEntry[] }) {
    return (
        <ol>
            {entries.map((entry) => (
                <li
                    key={entry.position}
                    className="flex items-center gap-3 border-t border-oz-black/10 py-4 sm:gap-6"
                >
                    <span className="w-9 shrink-0 text-center font-oz-display text-3xl leading-none font-extrabold tabular-nums sm:w-16 sm:text-5xl">
                        {entry.position}
                    </span>
                    <SongCoverTile
                        track={entry}
                        className="size-14 sm:size-20"
                    />
                    <div className="min-w-0 flex-1">
                        <p className="truncate font-oz-display text-lg leading-tight font-extrabold sm:text-2xl">
                            {entry.title}
                        </p>
                        <p className="truncate text-sm text-oz-black/70 sm:text-base">
                            {entry.artist}
                        </p>
                        <p className="mt-1 truncate text-xs text-oz-black/60 sm:text-sm">
                            {t('Played :count×', { count: entry.plays })}
                            {entry.weeks > 1 &&
                                ` · ${t(':count weeks on the chart', { count: entry.weeks })}`}
                        </p>
                    </div>
                    <Movement entry={entry} />
                </li>
            ))}
        </ol>
    );
}

/** Up, down or level with last week; otherwise new, or back after a break. */
function Movement({ entry }: { entry: ChartEntry }) {
    const { position, previous, weeks } = entry;

    if (previous === null) {
        return (
            <span className="shrink-0 rounded-full bg-oz-yellow px-3 py-1 text-xs font-bold">
                {weeks > 1 ? t('Back in') : t('New')}
            </span>
        );
    }

    const steps = previous - position;
    const Icon = steps > 0 ? ArrowUp : steps < 0 ? ArrowDown : Minus;

    return (
        <span className="flex shrink-0 items-center gap-1 text-sm font-bold tabular-nums">
            <Icon className="size-4" aria-hidden />
            <span aria-hidden>{steps !== 0 && Math.abs(steps)}</span>
            <span className="sr-only">
                {t('Last week: number :position', { position: previous })}
            </span>
        </span>
    );
}
