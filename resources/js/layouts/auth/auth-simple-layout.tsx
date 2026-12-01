import { Link } from '@inertiajs/react';
import { BrandLogo } from '@/components/station/brand-logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/** Full-page auth steps (confirm password, reset password, 2FA code…) in the OZ look. */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-8 bg-oz-paper px-4 py-10 font-oz text-oz-black">
            <Link
                href={home()}
                className="rounded focus-visible:ring-4 focus-visible:ring-oz-yellow focus-visible:outline-none"
            >
                <BrandLogo brand="oz-media" className="h-12" />
            </Link>

            <main className="w-full max-w-md rounded-[2rem] bg-oz-white p-6 sm:p-8">
                <h1 className="font-oz-display text-3xl font-extrabold tracking-tight">
                    {title}
                </h1>
                {description && (
                    <p className="mt-2 text-oz-ink">{description}</p>
                )}
                <div className="mt-6">{children}</div>
            </main>
        </div>
    );
}
