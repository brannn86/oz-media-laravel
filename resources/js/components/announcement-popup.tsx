import { t } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { GoogleLink } from '@/components/auth/auth-dialog';
import { BrandLogo } from '@/components/station/brand-logo';
import { ozPrimaryButtonClass } from '@/components/station/oz-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

type Announcement = {
    id: number;
    title: string;
    body: string | null;
    show_login_button: boolean;
    google_sign_in: boolean;
};

/** The id of the last announcement this browser closed. */
const STORAGE_KEY = 'oz-announcement-closed';

function closedId(): string | null {
    try {
        return window.localStorage.getItem(STORAGE_KEY);
    } catch {
        return null;
    }
}

function rememberClosed(id: number): void {
    try {
        window.localStorage.setItem(STORAGE_KEY, String(id));
    } catch {
        // Private mode or blocked storage: it just shows again next visit.
    }
}

/**
 * The admin's announcement (Admin › Station › Announcements), shown once per
 * browser. Closing it remembers its id, so only a newer one pops up again.
 */
export function AnnouncementPopup({ brand = 'oz-media' }: { brand?: string }) {
    const page = usePage<{ announcement: Announcement | null }>();
    const { announcement, auth } = page.props;
    const [open, setOpen] = useState(false);

    // After mount: the server render can't see this browser's storage.
    useEffect(() => {
        if (announcement && closedId() !== String(announcement.id)) {
            setOpen(true);
        }
    }, [announcement?.id]);

    if (!announcement) {
        return null;
    }

    const close = () => {
        rememberClosed(announcement.id);
        setOpen(false);
    };

    const showLogin =
        announcement.show_login_button &&
        announcement.google_sign_in &&
        !auth.user;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => (next ? setOpen(true) : close())}
        >
            <DialogContent className="max-h-[calc(100dvh-2rem)] gap-0 overflow-y-auto rounded-[2rem] border-none bg-oz-white p-0 font-oz text-oz-black sm:max-w-md">
                <div className="flex items-end gap-3 bg-oz-yellow pt-7 pr-4 pl-7 sm:pl-8">
                    <div className="min-w-0 flex-1 pb-6">
                        <BrandLogo brand={brand} className="h-12" />
                        <DialogTitle className="mt-6 font-oz-display text-3xl leading-none font-extrabold tracking-tight">
                            {announcement.title}
                        </DialogTitle>
                    </div>
                    {/* Ozzy presenting the news; feet on the header's edge. */}
                    <img
                        src="/images/ozzy/ozzy-mic.webp"
                        alt=""
                        aria-hidden
                        className="pointer-events-none mt-8 w-28 shrink-0 self-end select-none sm:w-36"
                    />
                </div>

                <div className="grid gap-4 px-7 pt-6 pb-7 sm:px-8">
                    {announcement.body ? (
                        <DialogDescription asChild>
                            <div
                                className="oz-prose text-oz-black"
                                dangerouslySetInnerHTML={{
                                    __html: announcement.body,
                                }}
                            />
                        </DialogDescription>
                    ) : (
                        <DialogDescription className="sr-only">
                            {announcement.title}
                        </DialogDescription>
                    )}
                    {showLogin && (
                        <div
                            onClickCapture={() =>
                                rememberClosed(announcement.id)
                            }
                        >
                            <GoogleLink returnPath={page.url} />
                        </div>
                    )}
                    <button
                        type="button"
                        onClick={close}
                        className={cn(ozPrimaryButtonClass, 'w-full')}
                    >
                        {t("Got it, let's explore")}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
