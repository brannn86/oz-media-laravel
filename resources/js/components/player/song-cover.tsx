import { Music } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import type { Track } from '@/types';

/** A song's album cover; nothing when there is none or it won't load. */
export function SongCover({
    track,
    className,
}: {
    track: Pick<Track, 'artwork_url'> | null;
    className?: string;
}) {
    const [broken, setBroken] = useState<string | null>(null);
    const src = track?.artwork_url;

    if (!src || src === broken) {
        return null;
    }

    // Decorative: the title and artist are always written next to it.
    return (
        <img
            key={src}
            src={src}
            alt=""
            loading="lazy"
            onError={() => setBroken(src)}
            className={cn('shrink-0 rounded-lg object-cover', className)}
        />
    );
}

/** For lists: a music note shows when a song has no cover, so the titles stay lined up. */
export function SongCoverTile({
    track,
    className,
}: {
    track: Pick<Track, 'artwork_url'>;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'relative grid shrink-0 place-items-center rounded-lg bg-oz-black/5 text-oz-black/40',
                className,
            )}
        >
            <Music className="size-5" aria-hidden />
            <SongCover track={track} className="absolute inset-0 size-full" />
        </div>
    );
}
