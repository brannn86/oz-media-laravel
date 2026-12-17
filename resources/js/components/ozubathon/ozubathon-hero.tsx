import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { HeroPlayer } from '@/components/player/hero-player';
import { LINEUP, TalentSlide } from '@/components/ozubathon/ozubathon-lineup';
import {
    OzubathonGround,
    OzubathonLockup,
    OzubathonMeter,
} from '@/components/ozubathon/ozubathon-parts';
import { useNow } from '@/hooks/use-now';
import { ozubathonClock } from '@/lib/ozubathon';
import { cn } from '@/lib/utils';
import { formatTime } from '@/lib/wib';
import stationRoutes from '@/routes/station';
import type { Broadcast, Ozubathon, Station } from '@/types';

const ASSETS = '/images/ozubathon';
// Decoded from the QR code printed on the call-to-action image.
const CTA_URL = 'https://bit.ly/KetentuanPostingTakeOZver?r=qr';
const SLIDE_MS = 7_000;
// The call to action, the logo lockup, then the lineup in rundown order.
const SLIDE_COUNT = 2 + LINEUP.length;
// The call to action's width; every slide shares it.
const SLIDE_WIDTH = 'mx-auto w-[min(86vw,22rem)] lg:mx-0 lg:w-full lg:max-w-[30rem]';

const slideClass = (active: boolean) =>
    active
        ? 'transition-[opacity,translate] duration-700 ease-out [grid-area:1/1]'
        : 'pointer-events-none translate-x-8 opacity-0 transition-[opacity,translate] duration-700 ease-out [grid-area:1/1] motion-reduce:translate-x-0';

/**
 * The station home hero while the Ozubathon theme is on: the poster's
 * collage made to work. The live player stuck onto the torn yellow band as
 * the poster's central sticker on the left, Ozzy and his boombox leaning out
 * from behind it; the logo lockup and the 55-hour meter on the right.
 * The player is the usual HeroPlayer, so radio, video, reactions and the
 * mini player behave exactly as without the theme.
 */
export function OzubathonHero({
    station,
    broadcast,
    event,
    banner,
}: {
    station: Station;
    broadcast: Broadcast;
    event: Ozubathon;
    banner?: ReactNode;
}) {
    const { current, next } = broadcast;
    // During the 55 hours the station is live even between scheduled shows.
    const now = useNow(Date.parse(broadcast.at), 60_000);
    const live = ozubathonClock(event, now).phase === 'live';
    const [slide, setSlide] = useState(0);
    // Stopped by the pause button or reduced motion; held while hovered or focused.
    const [stopped, setStopped] = useState(false);
    const [held, setHeld] = useState(false);
    // Slides shown so far: only those (and the next) load their photo.
    const [seen, setSeen] = useState(() => new Set([0]));
    const go = (to: number) => {
        const index = (to + SLIDE_COUNT) % SLIDE_COUNT;
        setSlide(index);
        setSeen((s) => (s.has(index) ? s : new Set(s).add(index)));
    };

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            setStopped(true);
        }
    }, []);

    useEffect(() => {
        if (stopped || held) {
            return;
        }

        const id = setTimeout(() => go(slide + 1), SLIDE_MS);

        return () => clearTimeout(id);
    }, [stopped, held, slide]);

    const slideProps = (index: number, className: string) => ({
        role: 'group',
        'aria-roledescription': 'slide',
        'aria-label': `${index + 1} / ${SLIDE_COUNT}`,
        inert: slide !== index,
        'aria-hidden': slide !== index,
        className: cn(slideClass(slide === index), className),
    });

    return (
        <section aria-labelledby="ozubathon-title" className="text-oz-black">
            {/* z-10: the ground isolates its layers, which would trap the
                hero's fixed mini player under the sections below. */}
            <OzubathonGround
                className="z-10"
                bandClassName="top-[12%] bottom-[22%] lg:top-[16%] lg:bottom-[20%]"
            >
                {/* The poster's props, half off the page. */}
                <img
                    src={`${ASSETS}/retro-mic.webp`}
                    alt=""
                    aria-hidden
                    className="ozb-slap pointer-events-none absolute right-[-2.5rem] bottom-[-4%] hidden w-36 -rotate-[10deg] [--ozb-delay:380ms] lg:block xl:right-[2%] xl:w-44"
                />
                <img
                    src={`${ASSETS}/headphones.webp`}
                    alt=""
                    aria-hidden
                    className="ozb-slap pointer-events-none absolute top-[-2.5rem] left-[-2rem] hidden w-40 rotate-[14deg] [--ozb-delay:460ms] lg:block xl:left-[3%]"
                />

                {/* Phones: lockup, player, meter (tune in first). Wide: the player
                    spanning both on the left, lockup over the meter on the right. */}
                <div className="relative mx-auto grid max-w-7xl grid-cols-[minmax(0,1fr)] gap-8 px-4 pt-6 pb-10 sm:px-6 sm:pt-8 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-x-12 lg:gap-y-8 lg:pt-10 lg:pb-14">
                    {/* The Take OZver call to action, the logo lockup and the
                        lineup take turns in one cell. max-lg:pb-10: room for
                        Ozzy, who leans over the card top on phones. Wide: the
                        cell runs behind the meter so the mic stand and the
                        performers stand lower; the lockup's padding keeps it
                        clear. */}
                    <div
                        role="region"
                        aria-roledescription="carousel"
                        aria-label="Ozubathon"
                        className="relative grid max-lg:pb-10 lg:col-start-2 lg:row-start-1 lg:-mb-20 lg:self-end"
                        onMouseEnter={() => setHeld(true)}
                        onMouseLeave={() => setHeld(false)}
                        onFocus={() => setHeld(true)}
                        onBlur={() => setHeld(false)}
                    >
                        <h1 id="ozubathon-title" className="sr-only">
                            55 Ozubathon: loud and live
                        </h1>

                        {/* The poster's black tape, as buttons. */}
                        <div
                            className={`${SLIDE_WIDTH} pointer-events-none absolute inset-x-0 top-0 z-20`}
                        >
                            <div className="pointer-events-auto inline-flex -rotate-2 items-center gap-0.5 rounded-full border-2 border-oz-white bg-oz-black p-0.5 text-oz-white shadow-[0_8px_16px_-6px_rgba(0,0,0,0.5)]">
                                {[
                                    {
                                        label: t('Previous slide'),
                                        icon: ChevronLeft,
                                        onClick: () => go(slide - 1),
                                    },
                                    {
                                        label: stopped
                                            ? t('Play slides')
                                            : t('Pause slides'),
                                        icon: stopped ? Play : Pause,
                                        onClick: () => setStopped((s) => !s),
                                    },
                                    {
                                        label: t('Next slide'),
                                        icon: ChevronRight,
                                        onClick: () => go(slide + 1),
                                    },
                                ].map(({ label, icon: Icon, onClick }) => (
                                    <button
                                        key={label}
                                        type="button"
                                        aria-label={label}
                                        onClick={onClick}
                                        className="grid size-9 cursor-pointer place-items-center rounded-full hover:bg-oz-white/15 focus-visible:ring-2 focus-visible:ring-ozb-yellow focus-visible:outline-none"
                                    >
                                        <Icon className="size-5" aria-hidden />
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div {...slideProps(0, `${SLIDE_WIDTH} self-end`)}>
                            <a
                                href={CTA_URL}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="relative block rounded-lg focus-visible:ring-4 focus-visible:ring-oz-black focus-visible:outline-none"
                            >
                                <img
                                    src={`${ASSETS}/cta-takeozver.webp`}
                                    alt="Yuk siaran di OZ Radio! Scan here, deadline 21 December 2026"
                                    className="ozb-slap w-full drop-shadow-[0_10px_14px_rgba(0,0,0,0.28)] [--ozb-delay:120ms]"
                                />
                                {/* Under the QR code, which spans 57%–96% across
                                    and ends 64% down the image. */}
                                <span
                                    aria-hidden
                                    className="absolute top-[67%] right-[4%] left-[57%] flex flex-col items-center gap-1.5 font-ozb-display leading-none tracking-wide uppercase"
                                >
                                    <span className="ozb-slap -rotate-[4deg] bg-oz-black px-3 py-1.5 text-lg text-oz-white shadow-[0_8px_16px_-6px_rgba(0,0,0,0.5)] [--ozb-delay:220ms] sm:text-2xl">
                                        Deadline
                                    </span>
                                    <span className="ozb-slap rotate-[2deg] border-[3px] border-oz-black bg-oz-white px-2 py-1 text-center text-base whitespace-nowrap text-oz-black shadow-[0_8px_16px_-6px_rgba(0,0,0,0.45)] [--ozb-delay:300ms] sm:text-xl">
                                        21 December 2026
                                    </span>
                                </span>
                            </a>
                        </div>
                        {/* Its heading is an h2: the h1 above already names the event. */}
                        <div {...slideProps(1, 'self-end lg:pb-20')}>
                            <OzubathonLockup event={event} as="h2" />
                        </div>
                        {/* Behind the lineup: just the logo on its burst, up in
                            the top-right corner the performers leave free. */}
                        <div
                            aria-hidden
                            className={cn(
                                slideClass(slide >= 2),
                                SLIDE_WIDTH,
                                'relative aspect-[960/1223] self-end',
                            )}
                        >
                            <div className="absolute top-[1%] right-[1%] w-[38%]">
                                <img
                                    src={`${ASSETS}/burst.webp`}
                                    alt=""
                                    className="absolute top-1/2 left-1/2 w-[92%] max-w-none -translate-x-1/2 -translate-y-1/2 -rotate-6"
                                />
                                <img
                                    src={`${ASSETS}/logo.svg`}
                                    alt=""
                                    className="relative w-full rotate-3 drop-shadow-[0_10px_14px_rgba(0,0,0,0.28)]"
                                />
                            </div>
                        </div>
                        {LINEUP.map((talent, i) => (
                            <div
                                key={talent.image}
                                {...slideProps(i + 2, `${SLIDE_WIDTH} self-end`)}
                            >
                                <TalentSlide
                                    talent={talent}
                                    load={seen.has(i + 2) || slide + 1 === i + 2}
                                    active={slide === i + 2}
                                />
                            </div>
                        ))}
                    </div>

                    <div className="relative lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:self-center">
                        <div className="relative rounded-[2rem] bg-oz-white p-3 shadow-[0_22px_45px_-18px_rgba(0,0,0,0.55)] sm:p-4">
                            {/* In front of the card, leaning on its outer lower
                                corner: past the video, so it never covers the
                                player's controls, and above the sponsor banner.
                                Mirrored on wide screens, where that corner is
                                the left one. */}
                            <div className="pointer-events-none absolute -top-[6.5rem] right-[-0.25rem] z-10 w-20 rotate-6 sm:-top-32 sm:w-32 lg:top-auto lg:right-auto lg:bottom-[-7%] lg:left-[-13%] lg:w-[17%] lg:-scale-x-100 lg:-rotate-[8deg]">
                                <img
                                    src={`${ASSETS}/ozzy-boombox.webp`}
                                    alt=""
                                    aria-hidden
                                    className="ozb-slap w-full [--ozb-delay:520ms]"
                                />
                            </div>
                            <HeroPlayer
                                broadcast={broadcast}
                                header={
                                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1 font-ozb text-sm font-semibold sm:text-base">
                                        <span className="inline-flex items-center gap-2 rounded-full bg-oz-black px-3 py-1 text-sm font-bold text-oz-white">
                                            <span
                                                className={
                                                    current || live
                                                        ? 'size-2 rounded-full bg-oz-red'
                                                        : 'size-2 rounded-full bg-oz-white/40'
                                                }
                                            />
                                            {current
                                                ? t('On air now')
                                                : live
                                                  ? 'Ozubathon live'
                                                  : t('Off air')}
                                        </span>
                                        {current && (
                                            <span>
                                                {current.program.title}, until{' '}
                                                {formatTime(current.ends_at)}{' '}
                                                WIB
                                            </span>
                                        )}
                                    </p>
                                }
                            />
                        </div>

                        <p className="relative mt-4 ml-2 inline-flex max-w-full rotate-[-1.5deg] flex-wrap items-center gap-x-3 gap-y-1 bg-oz-black px-3 py-2 font-ozb text-sm text-oz-white shadow-[0_10px_20px_-8px_rgba(0,0,0,0.5)]">
                            <span className="font-ozb-display text-base tracking-wide text-ozb-yellow uppercase">
                                {t('Up next')}
                            </span>
                            <span className="min-w-0 font-semibold">
                                {next
                                    ? `${next.program.title}, ${formatTime(next.starts_at)} WIB`
                                    : t('The schedule is being updated.')}
                            </span>
                            <Link
                                href={stationRoutes.programs(station.slug)}
                                className="rounded font-semibold underline decoration-ozb-yellow decoration-2 underline-offset-4 hover:text-ozb-yellow focus-visible:ring-2 focus-visible:ring-ozb-yellow focus-visible:outline-none"
                            >
                                {t('Full schedule')}
                            </Link>
                        </p>
                    </div>

                    <OzubathonMeter
                        event={event}
                        initialNow={Date.parse(broadcast.at)}
                        className="-rotate-1 lg:col-start-2 lg:row-start-2 lg:self-start"
                    />

                    {/* Full width under both columns on wide screens; after the
                        meter on phones. */}
                    {banner && (
                        <div className="min-w-0 lg:col-span-2 lg:row-start-3">
                            {banner}
                        </div>
                    )}
                </div>
            </OzubathonGround>
        </section>
    );
}
