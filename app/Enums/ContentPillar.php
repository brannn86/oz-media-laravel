<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ContentPillar: string implements HasLabel
{
    case Music = 'music';
    case Lifestyle = 'lifestyle';
    case OnAir = 'on_air';
    case Community = 'community';
    case Event = 'event';
    case Brand = 'brand';

    public function getLabel(): string
    {
        return match ($this) {
            self::Music => 'Music & Entertainment',
            self::Lifestyle => 'Lifestyle & Youth/Trend',
            self::OnAir => 'OZ On Air',
            self::Community => 'Community',
            self::Event => 'Event & Experience',
            self::Brand => 'Brand & Partnership',
        };
    }
}
