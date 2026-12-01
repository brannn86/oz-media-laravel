import { t } from '@/lib/i18n';
import { ContentPage } from '@/components/station/content-page';

export default function StationPrivacy() {
    return (
        <ContentPage
            heading={t('Privacy policy')}
            emptyText={t('The privacy policy will be published here.')}
        />
    );
}
