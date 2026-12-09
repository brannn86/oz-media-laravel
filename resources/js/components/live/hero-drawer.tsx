import { t } from '@/lib/i18n';
import { ChevronDown, MessageCircle } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useChat } from '@/components/chat/chat-context';
import { useLive } from '@/components/live/live-context';
import { LiveDrawer } from '@/components/live/live-drawer';
import { cn } from '@/lib/utils';

/**
 * Chat and requests under the home hero player: a handle that drops the
 * drawer down over the page. The drawer is portalled to <body> and laid on
 * top, so opening it never moves the page, and the hero's clipping (the
 * Ozubathon ground hides its overflow) can't cut it off.
 */
export function HeroDrawer() {
    const live = useLive();
    const { unread } = useChat();
    const handleRef = useRef<HTMLButtonElement>(null);
    const open = live.drawerOpen && live.drawerPlace === 'hero';
    const [box, setBox] = useState<{
        top: number;
        left: number;
        width: number;
    } | null>(null);

    // Page coordinates under the handle, kept fresh as the layout shifts.
    useLayoutEffect(() => {
        const handle = handleRef.current;

        if (!open || !handle) {
            return;
        }

        const measure = () => {
            const rect = handle.getBoundingClientRect();
            setBox({
                top: rect.bottom + window.scrollY,
                left: rect.left + window.scrollX,
                width: rect.width,
            });
        };

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(document.body);
        window.addEventListener('resize', measure);

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', measure);
        };
    }, [open]);

    // Leaving the page closes it, else it would still count as open elsewhere.
    const openRef = useRef(open);
    openRef.current = open;
    const { closeDrawer } = live;
    useEffect(
        () => () => {
            if (openRef.current) {
                closeDrawer();
            }
        },
        [closeDrawer],
    );

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                live.closeDrawer();
                handleRef.current?.focus();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [open, live]);

    return (
        <>
            <button
                ref={handleRef}
                type="button"
                onClick={() =>
                    open
                        ? live.closeDrawer()
                        : live.openDrawer(live.drawerTab, 'hero')
                }
                aria-expanded={open}
                className="mt-3 flex h-11 w-full items-center justify-between gap-3 rounded-full bg-oz-black px-5 text-sm font-bold text-oz-white transition-colors hover:bg-oz-ink focus-visible:ring-4 focus-visible:ring-oz-black/30 focus-visible:outline-none"
            >
                <span className="inline-flex items-center gap-2">
                    <MessageCircle className="size-4" aria-hidden />
                    {live.songRequests
                        ? t('Chat & Request')
                        : t('Live chat')}
                    {unread > 0 && !open && (
                        <span className="grid h-5 min-w-5 place-items-center rounded-full bg-oz-red px-1 text-[0.7rem] text-oz-white tabular-nums">
                            {unread > 99 ? '99+' : unread}
                            <span className="sr-only">
                                {' '}
                                {t('new messages')}
                            </span>
                        </span>
                    )}
                </span>
                <ChevronDown
                    className={cn(
                        'size-5 transition-transform',
                        open && 'rotate-180',
                    )}
                    aria-hidden
                />
            </button>
            {open &&
                box &&
                createPortal(
                    <LiveDrawer
                        place="hero"
                        style={{
                            top: box.top + 8,
                            left: box.left,
                            width: box.width,
                        }}
                        className="absolute z-20 h-[min(32rem,70svh)] overflow-hidden rounded-3xl ring-1 ring-oz-black/10 motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-top-2"
                    />,
                    document.body,
                )}
        </>
    );
}
