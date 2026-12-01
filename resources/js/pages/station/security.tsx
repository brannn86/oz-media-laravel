import { t } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import { SettingsCard } from '@/components/station/settings-card';
import stationRoutes from '@/routes/station';
import type { StationPageProps } from '@/types';

// oxfmt-ignore
type Props = StationPageProps & ManagePasskeysProps & ManageTwoFactorProps;

/**
 * Two-factor authentication and passkeys. Reached from the profile page, and
 * only after confirming the password (the changes here need a fresh one).
 */
export default function StationSecurity() {
    const props = usePage<Props>().props;
    const { station, meta } = props;

    return (
        <>
            <Head title={meta.title} />

            <section className="bg-oz-paper">
                <div className="mx-auto max-w-3xl px-4 pt-8 pb-16 sm:px-6 sm:pt-12">
                    <nav aria-label="Breadcrumb">
                        <ol className="flex flex-wrap items-center gap-1.5 text-sm">
                            <li>
                                <Link
                                    href={stationRoutes.profile(station.slug)}
                                    className="rounded font-bold decoration-oz-yellow decoration-2 underline-offset-4 hover:underline focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none"
                                >
                                    {t('Your profile')}
                                </Link>
                            </li>
                            <li className="flex items-center gap-1.5 text-oz-ink/70">
                                <ChevronRight
                                    className="size-4 text-oz-ink/50"
                                    aria-hidden
                                />
                                {t('Security')}
                            </li>
                        </ol>
                    </nav>

                    <h1 className="mt-6 font-oz-display text-4xl font-extrabold tracking-tight sm:text-5xl">
                        {t('Security')}
                    </h1>
                    <p className="mt-2 text-lg text-oz-ink">
                        {t(
                            'Add a second step or a passkey for a safer, faster log in.',
                        )}
                    </p>

                    <div className="mt-8 grid gap-6">
                        {props.canManageTwoFactor && (
                            <SettingsCard>
                                <ManageTwoFactor {...props} />
                            </SettingsCard>
                        )}
                        {props.canManagePasskeys && (
                            <SettingsCard>
                                <ManagePasskeys {...props} />
                            </SettingsCard>
                        )}
                    </div>
                </div>
            </section>
        </>
    );
}
