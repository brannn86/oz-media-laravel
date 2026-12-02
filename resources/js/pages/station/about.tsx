import { t } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AnnouncerCarousel } from '@/components/station/announcer-carousel';
import { ContentPage } from '@/components/station/content-page';
import { SectionHeading } from '@/components/station/page-heading';
import { ProgramCards } from '@/components/station/program-cards';
import { AnnouncerDialog } from '@/components/station/station-details';
import stationRoutes from '@/routes/station';
import type { AboutCard, CrewMember, StationPageProps } from '@/types';

/** Null when the section is switched off in Station settings. */
type Section<T> = { heading: string | null; items: T[] } | null;

type Props = StationPageProps & {
    cards: Section<AboutCard>;
    crew: Section<CrewMember>;
};

export default function StationAbout() {
    const { station, cards, crew } = usePage<Props>().props;
    const [crewOpen, setCrewOpen] = useState(false);
    // Keep showing the last person while the close animation runs.
    const [shownId, setShownId] = useState<number | null>(null);
    const shown = crew?.items.find((member) => member.id === shownId);

    return (
        <>
            <ContentPage
                heading={t('About :station', { station: station.name })}
                emptyText={t('Our story is being written. Check back soon.')}
            />

            {cards && cards.items.length > 0 && (
                <section
                    aria-labelledby="about-cards-title"
                    className="mx-auto max-w-7xl px-4 pb-16 sm:px-6 sm:pb-24"
                >
                    <SectionHeading
                        id="about-cards-title"
                        title={cards.heading || t('Get to know us')}
                    />
                    <ProgramCards
                        programs={cards.items}
                        href={(card) =>
                            stationRoutes.about.show({
                                station: station.slug,
                                slug: card.slug,
                            }).url
                        }
                    />
                </section>
            )}

            {crew && crew.items.length > 0 && (
                <section
                    aria-labelledby="crew-title"
                    className="bg-oz-yellow py-16 sm:py-24"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <SectionHeading
                            id="crew-title"
                            title={crew.heading || t('The crew')}
                        />
                    </div>
                    <AnnouncerCarousel
                        announcers={crew.items}
                        onOpen={(id) => {
                            setShownId(id);
                            setCrewOpen(true);
                        }}
                    />
                </section>
            )}

            {shown && (
                <AnnouncerDialog
                    announcer={shown}
                    programs={[]}
                    open={crewOpen}
                    onOpenChange={setCrewOpen}
                    onProgram={() => {}}
                    description={shown.role ?? undefined}
                />
            )}
        </>
    );
}
