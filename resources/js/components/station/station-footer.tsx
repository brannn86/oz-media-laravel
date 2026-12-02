import { Link } from '@inertiajs/react';
import { BrandIcon } from '@/components/station/brand-icon';
import { BrandLogo } from '@/components/station/brand-logo';
import { SocialLinks } from '@/components/station/social-links';
import { stationNavigation } from '@/components/station/station-header';
import { getLocale, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import stationRoutes from '@/routes/station';
import type { Station } from '@/types';

export function StationFooter({ station }: { station: Station }) {
    const { contact } = station;

    return (
        <footer className="bg-oz-black font-oz text-oz-white">
            <div className="mx-auto grid max-w-7xl gap-12 px-4 py-16 sm:px-6 md:grid-cols-[1.4fr_1fr_1fr]">
                <div>
                    <BrandLogo brand={station.slug} onDark className="h-20" />
                    {station.tagline && (
                        <p className="mt-5 max-w-xs font-oz-display text-2xl leading-tight font-extrabold text-oz-yellow">
                            {station.tagline}
                        </p>
                    )}
                    <SocialLinks
                        social={station.social}
                        className="mt-8"
                        tone="dark"
                        variant="icons"
                    />
                    {/* Up here: the floating Request/Chat buttons cover the bottom-right corner. */}
                    <LanguageSwitch className="mt-6" />
                </div>

                <nav aria-label="Footer">
                    <h2 className="text-sm font-semibold text-oz-white/50">
                        {t('Explore')}
                    </h2>
                    <ul className="mt-4 space-y-2">
                        {stationNavigation(station).map((item) => (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    className="font-semibold hover:text-oz-yellow"
                                >
                                    {item.label}
                                </Link>
                            </li>
                        ))}
                        <li>
                            <Link
                                href={stationRoutes.privacy(station.slug)}
                                className="font-semibold hover:text-oz-yellow"
                            >
                                {t('Privacy policy')}
                            </Link>
                        </li>
                    </ul>
                </nav>

                <div>
                    <h2 className="text-sm font-semibold text-oz-white/50">
                        {t('Get in touch')}
                    </h2>
                    <ul className="mt-4 space-y-2 text-oz-white/90">
                        {contact.whatsapp && (
                            <li>
                                <a
                                    href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`}
                                    className="inline-flex items-center gap-2 font-semibold hover:text-oz-yellow"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <BrandIcon brand="whatsapp" />
                                    WhatsApp {contact.whatsapp}
                                </a>
                            </li>
                        )}
                        {[contact.email, contact.email_2, contact.email_3]
                            .filter((email) => email)
                            .map((email) => (
                                <li key={email}>
                                    <a
                                        href={`mailto:${email}`}
                                        className="hover:text-oz-yellow"
                                    >
                                        {email}
                                    </a>
                                </li>
                            ))}
                        {contact.address && (
                            <li className="pt-2 text-sm leading-relaxed whitespace-pre-line text-oz-white/60">
                                {contact.map_url ? (
                                    <a
                                        href={contact.map_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="underline decoration-oz-white/30 underline-offset-4 hover:text-oz-yellow hover:decoration-oz-yellow"
                                    >
                                        {contact.address}
                                        <span className="sr-only">
                                            {' '}
                                            {t('(open in maps)')}
                                        </span>
                                    </a>
                                ) : (
                                    contact.address
                                )}
                            </li>
                        )}
                    </ul>
                </div>
            </div>
            <div className="border-t border-oz-white/10">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-6 text-sm text-oz-white/50 sm:px-6">
                    <p>
                        {t(':station is part of', { station: station.name })}{' '}
                        <Link
                            href={home()}
                            className="font-semibold text-oz-white hover:text-oz-yellow"
                        >
                            OZ Media
                        </Link>
                        .
                    </p>
                </div>
            </div>
        </footer>
    );
}

const LANGUAGES = [
    { code: 'id', label: 'ID', name: 'Bahasa Indonesia' },
    { code: 'en', label: 'EN', name: 'English' },
] as const;

/** Full page load on purpose: the server renders the page in the new language. */
function LanguageSwitch({ className }: { className?: string }) {
    return (
        <nav
            aria-label={t('Language')}
            className={cn('flex gap-1 font-bold', className)}
        >
            {LANGUAGES.map(({ code, label, name }) => (
                <a
                    key={code}
                    href={`/locale/${code}`}
                    lang={code}
                    hrefLang={code}
                    aria-label={name}
                    aria-current={code === getLocale() || undefined}
                    className={cn(
                        'rounded-full px-3 py-1 focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none',
                        code === getLocale()
                            ? 'bg-oz-yellow text-oz-black'
                            : 'text-oz-white/70 hover:text-oz-yellow',
                    )}
                >
                    {label}
                </a>
            ))}
        </nav>
    );
}
