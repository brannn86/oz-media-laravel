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
    case Podcast = 'podcast';

    public function getLabel(): string
    {
        return match ($this) {
            self::InstagramFeed => 'Instagram Feed/Reels',
            self::InstagramStory => 'Instagram Story',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::YouTubeShorts => 'YouTube Shorts',
            self::Website => 'Website',
            self::Podcast => 'Podcast',
        };
    }

    /**
     * Starting output target from SOP Tim Digital Bab 6-2, as min, max, the period it counts over
     * and the SOP's own wording. Stories are set per day (frames); the week's equivalent is 7×.
     * Podcast is a version in the SOP's example (Tim Produksi Bab 4-2) but has no target: null.
     *
     * shortcut: fixed to the SOP's starting numbers; make them editable by the Head in v2 ("target yang bisa diubah").
     *
     * @return array{min: int, max: int, period: 'week'|'month', sop: string}|null
     */
    public function target(): ?array
    {
        return match ($this) {
            self::InstagramFeed, self::TikTok => ['min' => 5, 'max' => 7, 'period' => 'week', 'sop' => '5–7/minggu'],
            self::InstagramStory => ['min' => 21, 'max' => 56, 'period' => 'week', 'sop' => '3–8 frame/hari'],
            self::YouTubeShorts => ['min' => 3, 'max' => 5, 'period' => 'week', 'sop' => '3–5/minggu'],
            self::YouTube => ['min' => 2, 'max' => 4, 'period' => 'month', 'sop' => '2–4/bulan'],
            self::Website => ['min' => 2, 'max' => 4, 'period' => 'week', 'sop' => '2–4 artikel/minggu'],
            self::Podcast => null,
        };
    }
}
