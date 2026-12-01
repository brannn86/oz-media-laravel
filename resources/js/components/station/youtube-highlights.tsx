import { Play } from 'lucide-react';
import { useState } from 'react';
import { t } from '@/lib/i18n';
import type { SocialHighlight } from '@/types';

/**
 * OZ's long YouTube videos laid out like a YouTube watch page: the first in
 * a big embedded player, the next ones stacked beside it (below on phones).
 * Picking one plays it in the big player.
 */
export function YouTubeHighlights({ videos }: { videos: SocialHighlight[] }) {
    const playable = videos.filter((video) => video.embed_url);
    const [currentId, setCurrentId] = useState(playable[0]?.id);
    const [picked, setPicked] = useState(false);
    const current =
        playable.find((video) => video.id === currentId) ?? playable[0];

    if (!current) {
        return null;
    }

    const others = playable.filter((video) => video.id !== current.id);

    return (
        <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <div>
                <div className="aspect-video overflow-hidden rounded-3xl bg-oz-black">
                    <iframe
                        // A new iframe per video, autoplaying once a visitor picked it.
                        key={current.id}
                        src={`${current.embed_url}${picked ? '&autoplay=1' : ''}`}
                        title={current.title}
                        loading="lazy"
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                        referrerPolicy="strict-origin-when-cross-origin"
                        allowFullScreen
                        className="size-full"
                    />
                </div>
                <p className="mt-4 font-oz-display text-xl leading-tight font-extrabold tracking-tight sm:text-2xl">
                    {current.title}
                </p>
            </div>

            {others.length > 0 && (
                <ul className="grid content-start gap-4">
                    {others.map((video) => (
                        <li key={video.id}>
                            <button
                                type="button"
                                onClick={() => {
                                    setCurrentId(video.id);
                                    setPicked(true);
                                }}
                                aria-label={t('Play :title', {
                                    title: video.title,
                                })}
                                className="group flex w-full items-start gap-4 rounded-2xl text-left focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none"
                            >
                                <span className="relative aspect-video w-40 shrink-0 overflow-hidden rounded-xl bg-oz-red sm:w-44">
                                    {video.thumbnail_url && (
                                        <img
                                            src={video.thumbnail_url}
                                            alt=""
                                            loading="lazy"
                                            className="size-full object-cover transition-transform duration-500 group-hover:scale-105"
                                        />
                                    )}
                                    <span className="absolute right-2 bottom-2 grid size-7 place-items-center rounded-full bg-oz-yellow text-oz-black">
                                        <Play
                                            className="size-3 translate-x-px fill-current"
                                            aria-hidden
                                        />
                                    </span>
                                </span>
                                <span className="line-clamp-3 pt-1 font-semibold group-hover:underline">
                                    {video.title}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
