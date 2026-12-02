import { t } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { CoverImage } from '@/components/station/cover-image';
import stationRoutes from '@/routes/station';
import type { AboutCard, StationPageProps } from '@/types';

type Props = StationPageProps & {
    card: AboutCard;
    /** Sanitized server-side. */
    body: string | null;
};

/** One About card on its own page. */
export default function StationAboutCard() {
    const { station, meta, card, body } = usePage<Props>().props;

    return (
        <>
            <Head title={meta.title} />

            <article className="mx-auto max-w-4xl px-4 pt-8 pb-20 sm:px-6 sm:pt-12">
                <nav aria-label="Breadcrumb">
                    <ol className="flex flex-wrap items-center gap-1.5 text-sm">
                        <li>
                            <Link
                                href={stationRoutes.about(station.slug)}
                                className="rounded font-bold decoration-oz-yellow decoration-2 underline-offset-4 hover:underline focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none"
                            >
                                {t('About')}
                            </Link>
                        </li>
                        <li className="flex items-center gap-1.5 text-oz-ink/70">
                            <ChevronRight
                                className="size-4 text-oz-ink/50"
                                aria-hidden
                            />
                            {card.title}
                        </li>
                    </ol>
                </nav>

                <h1 className="mt-6 font-oz-display text-4xl leading-[1] font-extrabold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                    {card.title}
                </h1>

                {card.cover_image_url && (
                    <CoverImage
                        src={card.cover_image_url}
                        label={card.title}
                        className="mt-10 aspect-[5/4] w-full rounded-[1.75rem]"
                    />
                )}

                {body ? (
                    <div
                        className="oz-prose mt-10 max-w-[68ch]"
                        dangerouslySetInnerHTML={{ __html: body }}
                    />
                ) : (
                    <p className="mt-10 text-lg text-oz-ink">
                        {t('More on this soon.')}
                    </p>
                )}
            </article>
        </>
    );
}
