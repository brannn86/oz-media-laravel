<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What kind of material a content item is, for the brief lead time of SOP Tim Digital Bab 4
 * (Brief Produksi: ≥ 7 working days before publishing for video, ≥ 3 for design; marked Usulan).
 */
enum MediaType: string implements HasLabel
{
    case Video = 'video';
    case Design = 'design';
    case Photo = 'photo';
    case Article = 'article';
    case Audio = 'audio';

    public function getLabel(): string
    {
        return match ($this) {
            self::Video => 'Video',
            self::Design => 'Desain grafis',
            self::Photo => 'Foto',
            self::Article => 'Artikel',
            self::Audio => 'Audio',
        };
    }

    /** Working days the brief should come in before publishing; null when the SOP sets none. */
    public function briefLeadDays(): ?int
    {
        return match ($this) {
            self::Video => 7,
            self::Design => 3,
            default => null,
        };
    }
}
