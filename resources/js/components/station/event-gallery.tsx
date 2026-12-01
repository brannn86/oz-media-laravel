import { t } from '@/lib/i18n';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { CoverImage } from '@/components/station/cover-image';
import { cn } from '@/lib/utils';
import type { StationEvent } from '@/types';

const reducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const arrowClass =
    'absolute top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-oz-white/90 text-oz-black shadow-lg transition-transform hover:scale-105 focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none';

/**
 * An event's photos (poster first) as a swipeable, scroll-snapping strip.
 * Arrows, arrow keys and thumbnails move it, wrapping round at either end;
 * the counter and thumbnails follow whichever photo is in view.
 */
export function EventGallery({
    photos,
    title,
}: {
    photos: StationEvent['photos'];
    title: string;
}) {
    const trackRef = useRef<HTMLUListElement>(null);
    const thumbsRef = useRef<HTMLDivElement>(null);
    const [current, setCurrent] = useState(0);

    const show = (index: number) => {
        const track = trackRef.current;
        const target = (index + photos.length) % photos.length;

        track?.scrollTo({
            left: target * track.clientWidth,
            behavior: reducedMotion() ? 'auto' : 'smooth',
        });
    };

    const onScroll = () => {
        const track = trackRef.current;

        if (!track) {
            return;
        }

        const index = Math.round(track.scrollLeft / (track.clientWidth || 1));

        if (index !== current) {
            setCurrent(index);
            // Keep the active thumbnail in view without scrolling the page.
            const strip = thumbsRef.current;
            const thumb = strip?.children[index] as HTMLElement | undefined;

            if (strip && thumb) {
                strip.scrollTo({
                    left:
                        thumb.offsetLeft -
                        (strip.clientWidth - thumb.clientWidth) / 2,
                    behavior: reducedMotion() ? 'auto' : 'smooth',
                });
            }
        }
    };

    const onKeyDown = (event: KeyboardEvent) => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            show(current + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    };

    if (photos.length === 1) {
        return (
            <CoverImage
                src={photos[0].url}
                label={title}
                alt={t('Poster for :title', { title })}
                className="aspect-video w-full rounded-2xl"
            />
        );
    }

    return (
        <figure
            aria-roledescription="carousel"
            aria-label={t('Photos of :title', { title })}
        >
            <div className="relative">
                <ul
                    ref={trackRef}
                    onScroll={onScroll}
                    onKeyDown={onKeyDown}
                    tabIndex={0}
                    aria-label={t('Photos, use the arrow keys to move')}
                    className="flex aspect-video snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto rounded-2xl focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none [&::-webkit-scrollbar]:hidden"
                >
                    {photos.map((photo, index) => (
                        <li
                            key={photo.url}
                            aria-roledescription="slide"
                            aria-label={`${index + 1} of ${photos.length}`}
                            className="w-full shrink-0 snap-center"
                        >
                            <CoverImage
                                src={photo.url}
                                label={title}
                                alt={
                                    index === 0
                                        ? t('Poster for :title', { title })
                                        : t(':title, photo :number', {
                                              title,
                                              number: index + 1,
                                          })
                                }
                                className="size-full"
                            />
                        </li>
                    ))}
                </ul>

                <button
                    type="button"
                    onClick={() => show(current - 1)}
                    aria-label={t('Previous photo')}
                    className={cn(arrowClass, 'left-3')}
                >
                    <ChevronLeft className="size-6" aria-hidden />
                </button>
                <button
                    type="button"
                    onClick={() => show(current + 1)}
                    aria-label={t('Next photo')}
                    className={cn(arrowClass, 'right-3')}
                >
                    <ChevronRight className="size-6" aria-hidden />
                </button>
                <span
                    aria-live="polite"
                    className="absolute right-3 bottom-3 rounded-full bg-oz-black/75 px-3 py-1 text-sm font-bold text-oz-white tabular-nums"
                >
                    {current + 1} / {photos.length}
                </span>
            </div>

            <div
                ref={thumbsRef}
                role="group"
                aria-label={t('Choose a photo')}
                className="mt-3 flex [scrollbar-width:none] gap-2 overflow-x-auto p-1 [&::-webkit-scrollbar]:hidden"
            >
                {photos.map((photo, index) => (
                    <button
                        key={photo.url}
                        type="button"
                        onClick={() => show(index)}
                        aria-label={t('Show photo :number', {
                            number: index + 1,
                        })}
                        aria-current={index === current || undefined}
                        className={cn(
                            'size-16 shrink-0 overflow-hidden rounded-xl transition focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none sm:size-20',
                            index === current
                                ? 'ring-3 ring-oz-black'
                                : 'opacity-60 hover:opacity-100',
                        )}
                    >
                        <img
                            src={photo.thumb_url}
                            alt=""
                            loading="lazy"
                            className="size-full object-cover"
                        />
                    </button>
                ))}
            </div>
        </figure>
    );
}
