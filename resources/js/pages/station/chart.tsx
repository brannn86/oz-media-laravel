import { t } from '@/lib/i18n';
import { Head, usePage } from '@inertiajs/react';
import { PageHeading } from '@/components/station/page-heading';
import { SongChart, chartWeek } from '@/components/station/song-chart';
import type { StationPageProps, WeeklyChart } from '@/types';

type Props = StationPageProps & { chart: WeeklyChart };

export default function StationChart() {
    const { station, meta, chart } = usePage<Props>().props;

    return (
        <>
            <Head title={meta.title} />
            <PageHeading
                title="OZ Top 10"
                intro={t(
                    'The songs :station played most last week. A new chart every Monday.',
                    { station: station.name },
                )}
                illustration={
                    <img
                        src="/images/ozzy/ozzy-grooving.webp"
                        alt=""
                        aria-hidden
                        className="w-44 sm:w-52 md:w-64"
                    />
                }
            />
            <section
                aria-label="OZ Top 10"
                className="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14"
            >
                {chart.entries.length === 0 ? (
                    <p className="py-10 text-lg text-oz-ink">
                        {t('No chart yet. Check back on Monday.')}
                    </p>
                ) : (
                    <>
                        <p className="mb-6 font-semibold">{chartWeek(chart)}</p>
                        <SongChart entries={chart.entries} />
                    </>
                )}
            </section>
        </>
    );
}
