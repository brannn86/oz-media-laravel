import { t } from '@/lib/i18n';
import { Music } from 'lucide-react';
import { usePlayer } from '@/components/player/player-context';
import { SongCover } from '@/components/player/song-cover';
import { SectionHeading } from '@/components/station/page-heading';
import { formatTime } from '@/lib/wib';

/**
 * Songs the stream played before the current one, newest first.
 * Updates live as songs change; hidden until there is history.
 */
export function RecentlyPlayed({ limit = 6 }: { limit?: number }) {
    const { recent } = usePlayer().nowPlaying;

    if (recent.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="recently-played-title"
            className="mx-auto max-w-7xl px-4 pt-16 sm:px-6 sm:pt-24"
        >
            <SectionHeading
                id="recently-played-title"
                title={t('Recently played')}
            />
            <ol className="grid grid-cols-1 gap-x-8 sm:grid-cols-2 lg:grid-cols-3">
                {recent.slice(0, limit).map((track) => (
                    <li
                        key={track.id}
                        className="flex items-center gap-4 border-t border-oz-black/10 py-4"
                    >
                        {/* The note shows through when a song has no cover, so the titles stay lined up. */}
                        <div className="relative grid size-14 shrink-0 place-items-center rounded-lg bg-oz-black/5 text-oz-black/40">
                            <Music className="size-5" aria-hidden />
                            <SongCover
                                track={track}
                                className="absolute inset-0 size-full"
                            />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-oz-display text-lg leading-tight font-extrabold">
                                {track.title}
                            </p>
                            {track.artist && (
                                <p className="truncate text-sm text-oz-black/70">
                                    {track.artist}
                                </p>
                            )}
                        </div>
                        <time
                            dateTime={track.started_at}
                            className="shrink-0 text-sm font-semibold text-oz-black/60 tabular-nums"
                        >
                            {formatTime(track.started_at)}
                        </time>
                    </li>
                ))}
            </ol>
        </section>
    );
}
