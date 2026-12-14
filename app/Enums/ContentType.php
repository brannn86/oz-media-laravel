<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Content type decides who may approve (SOP Bab 5-1) and how fast (Bab 5-2).
 */
enum ContentType: string implements HasLabel
{
    case Rutin = 'rutin';
    case Komersial = 'komersial';
    case Event = 'event';
    case Sensitif = 'sensitif';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rutin => 'Konten Rutin',
            self::Komersial => 'Konten Komersial / Sponsor',
            self::Event => 'Konten Event Mendadak',
            self::Sensitif => 'Konten Sensitif / Krisis',
        };
    }

    /** The permission needed to approve this type. */
    public function permission(): string
    {
        return 'Approve:'.ucfirst($this->value);
    }

    /** Maximum approval time in working minutes; null = by urgency, agreed case by case. */
    public function slaMinutes(): ?int
    {
        return match ($this) {
            self::Rutin => 4 * 60,
            self::Komersial => 8 * 60, // one working day
            self::Event, self::Sensitif => null,
        };
    }
}
