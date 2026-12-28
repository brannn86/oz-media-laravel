import { t } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { AnnouncerCarousel } from '@/components/station/announcer-carousel';
import { BrandIcon } from '@/components/station/brand-icon';
import { EventRow } from '@/components/station/event-row';
import { HighlightTile } from '@/components/station/highlight-tile';
import { LeadStory, StoryItem } from '@/components/station/news-items';
import { OzubathonHero } from '@/components/ozubathon/ozubathon-hero';
import { OzubathonTicker } from '@/components/ozubathon/ozubathon-ticker';
import { OnAirHero } from '@/components/station/on-air-hero';
import { ProgramCards } from '@/components/station/program-cards';
import { RecentlyPlayed } from '@/components/station/recently-played';
import { SectionHeading } from '@/components/station/page-heading';
import { SongChart, chartWeek } from '@/components/station/song-chart';
import { SponsorBanner } from '@/components/station/sponsor-banner';
import type { Sponsor } from '@/components/station/sponsor-banner';
import { StationDetailsProvider } from '@/components/station/station-details';
import { YouTubeHighlights } from '@/components/station/youtube-highlights';
import { useHugText } from '@/hooks/use-hug-text';
import { cn } from '@/lib/utils';
import stationRoutes from '@/routes/station';
import type {
    Announcer,
    Post,
    Program,
    SocialHighlight,
    StationEvent,
    StationPageProps,
    WeeklyChart,
} from '@/types';

type Props = StationPageProps & {
    news: Post[];
    events: StationEvent[];
    /** Long YouTube videos: the first plays big, the rest beside it. */
    videos: SocialHighlight[];
    /** YouTube podcasts, laid out like `videos`. */
    podcasts: SocialHighlight[];
    /** Short-form clips only (Shorts, TikTok, Reels). */
    highlights: SocialHighlight[];
    programs: Program[];
    announcers: Announcer[];
    chart: WeeklyChart;
    /** Null while the ad space is switched off. */
    sponsor: Sponsor | null;
};

const moreLink =
    'shrink-0 rounded-full px-4 py-2 text-sm font-bold text-oz-black underline decoration-oz-yellow decoration-[3px] underline-offset-4 hover:decoration-oz-black focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none';

export default function StationHome() {
    const {
        station,
        broadcast,
        meta,
        news,
        events,
        videos,
        podcasts,
        highlights,
        programs,
        announcers,
        chart,
        sponsor,
    } = usePage<Props>().props;
    const [lead, ...rest] = news;
    const whatsapp = station.contact.whatsapp?.replace(/\D/g, '');
    const contactHeading = useRef<HTMLHeadingElement>(null);
    useHugText(contactHeading);

    const banner = sponsor && (
        <SponsorBanner sponsor={sponsor} stationName={station.name} />
    );

    return (
        <>
            <Head title={meta.title} />

            {station.ozubathon ? (
                <OzubathonHero
                    station={station}
                    broadcast={broadcast}
                    event={station.ozubathon}
                    banner={banner}
                />
            ) : (
                <OnAirHero
                    station={station}
                    broadcast={broadcast}
                    banner={banner}
                />
            )}

            {station.ozubathon && (
                <OzubathonTicker phrases={station.ozubathon.ticker} />
            )}

            <RecentlyPlayed />

            {chart.entries.length > 0 && (
                <section
                    aria-labelledby="chart-title"
                    className="mx-auto max-w-7xl px-4 pt-16 sm:px-6 sm:pt-24"
                >
                    <SectionHeading
                        id="chart-title"
                        title="OZ Top 10"
                        action={
                            <Link
                                href={stationRoutes.chart(station.slug)}
                                className={moreLink}
                            >
                                {t('Full chart')}
                            </Link>
                        }
                    />
                    <p className="mb-6 font-semibold">{chartWeek(chart)}</p>
                    <SongChart entries={chart.entries.slice(0, 5)} />
                </section>
            )}

            <StationDetailsProvider programs={programs} announcers={announcers}>
                {programs.length > 0 && (
                    <section
                        aria-labelledby="programs-title"
                        className="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24"
                    >
                        <SectionHeading
                            id="programs-title"
                            title={t('Our shows')}
                            action={
                                <Link
                                    href={stationRoutes.programs(station.slug)}
                                    className={moreLink}
                                >
                                    {t('Full schedule')}
                                </Link>
                            }
                        />
                        <ProgramCards programs={programs} />
                    </section>
                )}

                {announcers.length > 0 && (
                    <section
                        aria-labelledby="announcers-title"
                        className="bg-oz-yellow py-16 sm:py-24"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6">
                            <SectionHeading
                                id="announcers-title"
                                title={t('The voices')}
                                action={
                                    <Link
                                        href={stationRoutes.announcers(
                                            station.slug,
                                        )}
                                        className={cn(
                                            moreLink,
                                            'decoration-oz-black',
                                        )}
                                    >
                                        {t('All announcers')}
                                    </Link>
                                }
                            />
                        </div>
                        <AnnouncerCarousel announcers={announcers} />
                    </section>
                )}
            </StationDetailsProvider>

            {lead && (
                <section
                    aria-labelledby="news-title"
                    className="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24"
                >
                    <SectionHeading
                        id="news-title"
                        title="OZ News"
                        action={
                            <Link
                                href={stationRoutes.news.index(station.slug)}
                                className={moreLink}
                            >
                                {t('All stories')}
                            </Link>
                        }
                    />
                    <LeadStory post={lead} stationSlug={station.slug} />
                    {rest.length > 0 && (
                        <div className="mt-12 grid gap-8 border-t border-oz-black/10 pt-10 md:grid-cols-2">
                            {rest.map((post) => (
                                <StoryItem
                                    key={post.id}
                                    post={post}
                                    stationSlug={station.slug}
                                />
                            ))}
                        </div>
                    )}
                </section>
            )}

            {events.length > 0 && (
                <section aria-labelledby="events-title" className="bg-oz-paper">
                    <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24">
                        <SectionHeading
                            id="events-title"
                            title={t('Coming up')}
                            action={
                                <Link
                                    href={stationRoutes.events(station.slug)}
                                    className={moreLink}
                                >
                                    {t('All events')}
                                </Link>
                            }
                        />
                        <div className="divide-y divide-oz-black/10">
                            {events.map((event) => (
                                <EventRow
                                    key={event.id}
                                    event={event}
                                    withCover
                                />
                            ))}
                        </div>
                    </div>
                </section>
            )}

            {videos.length > 0 && (
                <section
                    aria-labelledby="videos-title"
                    className="pt-16 sm:pt-24"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <div className="mb-8 flex items-end justify-between gap-4">
                            <h2
                                id="videos-title"
                                className="font-oz-display text-3xl leading-none font-extrabold tracking-tight sm:text-4xl"
                            >
                                {t('Fresh on our YouTube')}
                            </h2>
                            {station.social.youtube && (
                                <a
                                    href={station.social.youtube}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={moreLink}
                                >
                                    {t('More on YouTube')}
                                </a>
                            )}
                        </div>
                        <YouTubeHighlights videos={videos} />
                    </div>
                </section>
            )}

            {podcasts.length > 0 && (
                <section
                    aria-labelledby="podcasts-title"
                    className="pt-16 sm:pt-24"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <h2
                            id="podcasts-title"
                            className="mb-8 font-oz-display text-3xl leading-none font-extrabold tracking-tight sm:text-4xl"
                        >
                            {t('Podcasts')}
                        </h2>
                        <YouTubeHighlights videos={podcasts} />
                    </div>
                </section>
            )}

            {highlights.length > 0 && (
                <section
                    aria-labelledby="highlights-title"
                    className="py-16 sm:py-24"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <h2
                            id="highlights-title"
                            className="mb-8 font-oz-display text-3xl leading-none font-extrabold tracking-tight sm:text-4xl"
                        >
                            {t('Seen on our socials')}
                        </h2>
                    </div>
                    <div className="mx-auto max-w-7xl">
                        <div className="flex snap-x gap-5 overflow-x-auto px-4 pb-4 sm:px-6">
                            {highlights.map((highlight) => (
                                <HighlightTile
                                    key={highlight.id}
                                    highlight={highlight}
                                />
                            ))}
                        </div>
                    </div>
                </section>
            )}

            <section
                aria-labelledby="contact-title"
                className="isolate overflow-hidden bg-oz-butter"
            >
                {/* Three natural-width columns with the spare room split evenly between them. */}
                <div className="mx-auto grid max-w-7xl gap-x-10 gap-y-8 px-4 pt-16 sm:px-6 sm:pt-20 md:grid-cols-[auto_auto_auto] md:items-end md:justify-between md:pt-0">
                    <div className="max-w-md md:py-20">
                        <h2
                            ref={contactHeading}
                            id="contact-title"
                            className="font-oz-display text-4xl leading-[0.95] font-extrabold tracking-tight text-balance sm:text-6xl"
                        >
                            {station.contact.heading}
                        </h2>
                    </div>
                    <dl className="grid gap-x-10 gap-y-5 text-base sm:grid-cols-[auto_auto] md:py-20">
                        {whatsapp && (
                            <div>
                                <dt className="text-sm font-semibold text-oz-black/60">
                                    WhatsApp
                                </dt>
                                <dd className="mt-1 font-semibold">
                                    <a
                                        href={`https://wa.me/${whatsapp}`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-2 hover:underline"
                                    >
                                        <BrandIcon brand="whatsapp" />
                                        {station.contact.whatsapp}
                                    </a>
                                </dd>
                            </div>
                        )}
                        {station.contact.email && (
                            <div>
                                <dt className="text-sm font-semibold text-oz-black/60">
                                    Email
                                </dt>
                                <dd className="mt-1 font-semibold break-words sm:whitespace-nowrap">
                                    <a
                                        href={`mailto:${station.contact.email}`}
                                        className="hover:underline"
                                    >
                                        {station.contact.email}
                                    </a>
                                </dd>
                            </div>
                        )}
                        {station.contact.address && (
                            <div className="sm:col-span-2">
                                <dt className="text-sm font-semibold text-oz-black/60">
                                    {t('Studio')}
                                </dt>
                                <dd className="mt-1 font-semibold whitespace-pre-line">
                                    {station.contact.map_url ? (
                                        <a
                                            href={station.contact.map_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="underline decoration-oz-black/30 underline-offset-4 hover:decoration-oz-black"
                                        >
                                            {station.contact.address}
                                            <span className="sr-only">
                                                {' '}
                                                {t('(open in maps)')}
                                            </span>
                                        </a>
                                    ) : (
                                        station.contact.address
                                    )}
                                </dd>
                            </div>
                        )}
                    </dl>
                    <div className="pointer-events-none relative self-end justify-self-end select-none md:justify-self-auto">
                        {/* Logogram "sun" behind Ozzy; the section clips its lower half. */}
                        <AppLogoIcon className="absolute top-0 right-1/4 -z-10 w-[180%] max-w-none [mask-image:linear-gradient(to_bottom,#000_30%,rgb(0_0_0/0.5)_65%)] fill-current text-oz-white/60" />
                        <img
                            src="/images/ozzy/ozzy-speaker.webp"
                            alt=""
                            aria-hidden
                            className="w-36 sm:w-44 lg:w-52"
                        />
                    </div>
                </div>
            </section>
        </>
    );
}
