<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * An OZ account whose figures the analyst enters each month (one row per account;
 * Reels/Story or Shorts are inside their account's figures).
 */
enum MetricChannel: string implements HasLabel
{
    case Instagram = 'instagram';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case Website = 'website';

    public function getLabel(): string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::Website => 'Website & Streaming',
        };
    }
}
