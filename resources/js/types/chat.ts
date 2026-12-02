/** See app/Http/Resources/Chat*Resource.php and AccountResource.php. */

export type ChatUser = {
    /** Null for a YouTube author (no account here). */
    id: number | null;
    name: string;
    avatar_url: string | null;
    is_staff: boolean;
};

export type ChatMessage = {
    id: number;
    body: string;
    is_pinned: boolean;
    source: 'website' | 'youtube';
    /** Website messages sent while the station is live on YouTube. */
    youtube_status: 'pending' | 'sent' | 'failed' | null;
    created_at: string;
    user: ChatUser;
};

export type ChatSettings = {
    channel: string;
    slow_mode_seconds: number;
    cooldown_seconds: number;
    max_length: number;
};

export type Account = ChatUser & {
    id: number;
    email: string;
    has_password: boolean;
    has_google: boolean;
    chat_muted_until: string | null;
    points_balance: number;
    current_streak_days: number;
};

export type SharedChatProps = {
    settings: ChatSettings;
    google_sign_in: boolean;
};
