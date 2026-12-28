import { useState } from 'react';
import { cn } from '@/lib/utils';
import type { Track } from '@/types';

/** A song's album cover; nothing when there is none or it won't load. */
export function SongCover({
    track,
    className,
}: {
    track: Track | null;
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
