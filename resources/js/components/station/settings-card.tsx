import type { ReactNode } from 'react';

/** A white card of account settings on the station profile pages. */
export function SettingsCard({
    title,
    text,
    children,
}: {
    title?: string;
    text?: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-[2rem] bg-oz-white p-6 sm:p-8">
            {title && (
                <h3 className="font-oz-display text-2xl font-extrabold tracking-tight">
                    {title}
                </h3>
            )}
            {text && <p className="mt-1 text-oz-ink">{text}</p>}
            <div className={title || text ? 'mt-6' : undefined}>{children}</div>
        </section>
    );
}
