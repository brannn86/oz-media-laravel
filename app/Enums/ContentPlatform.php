<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ContentPlatform: string implements HasLabel
{
    case InstagramFeed = 'instagram_feed';
    case InstagramStory = 'instagram_story';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case YouTubeShorts = 'youtube_shorts';
    case Website = 'website';

    public function getLabel(): string
    {
        return match ($this) {
            self::InstagramFeed => 'Instagram Feed/Reels',
            self::InstagramStory => 'Instagram Story',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::YouTubeShorts => 'YouTube Shorts',
            self::Website => 'Website',
        };
    }
}
