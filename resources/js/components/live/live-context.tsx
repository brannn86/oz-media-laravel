import { createContext, useCallback, useContext, useState } from 'react';
import type { ReactNode } from 'react';
import type { Account } from '@/types';

export type DrawerTab = 'chat' | 'requests';
/** Side panel (mini player, other pages) or dropping down under the home hero player. */
export type DrawerPlace = 'side' | 'hero';

type LiveApi = {
    /** The drawer holding Chat and Requests. */
    drawerOpen: boolean;
    drawerTab: DrawerTab;
    /** The station takes song requests (off: the drawer only has Chat). */
    songRequests: boolean;
    drawerPlace: DrawerPlace;
    openDrawer: (tab: DrawerTab, place?: DrawerPlace) => void;
    closeDrawer: () => void;
    /** The signed-in listener, kept fresh by heartbeats, votes and redemptions. */
    account: Account | null;
    updatePoints: (balance: number, streakDays?: number) => void;
};

const LiveContext = createContext<LiveApi | null>(null);

/**
 * Drawer and OZ Poin state for the station site. Lives in StationLayout so
 * both survive page navigation.
 */
export function LiveProvider({
    account: accountProp,
    songRequests,
    children,
}: {
    account: Account | null;
    songRequests: boolean;
    children: ReactNode;
}) {
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [drawerTab, setDrawerTab] = useState<DrawerTab>('chat');
    const [drawerPlace, setDrawerPlace] = useState<DrawerPlace>('side');

    // Follow the server's copy when it changes (login, page reload), but keep
    // optimistic point updates in between.
    const [accountProps, setAccountProps] = useState(accountProp);
    const [account, setAccount] = useState(accountProp);

    if (accountProps !== accountProp) {
        setAccountProps(accountProp);
        setAccount(accountProp);
    }

    const openDrawer = useCallback(
        (tab: DrawerTab, place: DrawerPlace = 'side') => {
            setDrawerTab(tab);
            setDrawerPlace(place);
            setDrawerOpen(true);
        },
        [],
    );
    const closeDrawer = useCallback(() => setDrawerOpen(false), []);

    const updatePoints = useCallback(
        (balance: number, streakDays?: number) =>
            setAccount((current) =>
                current
                    ? {
                          ...current,
                          points_balance: balance,
                          current_streak_days:
                              streakDays ?? current.current_streak_days,
                      }
                    : current,
            ),
        [],
    );

    return (
        <LiveContext.Provider
            value={{
                drawerOpen,
                // Requests switched off while that tab was open: show Chat.
                drawerTab: songRequests ? drawerTab : 'chat',
                songRequests,
                drawerPlace,
                openDrawer,
                closeDrawer,
                account,
                updatePoints,
            }}
        >
            {children}
        </LiveContext.Provider>
    );
}

export function useLive(): LiveApi {
    const live = useContext(LiveContext);

    if (!live) {
        throw new Error('useLive() must be used inside <LiveProvider>.');
    }

    return live;
}
