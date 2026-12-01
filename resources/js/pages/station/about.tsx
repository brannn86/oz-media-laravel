import { t } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { ContentPage } from '@/components/station/content-page';
import type { StationPageProps } from '@/types';

export default function StationAbout() {
    const { station } = usePage<StationPageProps>().props;

    return (
        <ContentPage
            heading={t('About :station', { station: station.name })}
            emptyText={t('Our story is being written. Check back soon.')}
        />
    );
}
