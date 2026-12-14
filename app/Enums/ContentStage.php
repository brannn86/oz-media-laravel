<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The Digital team's workflow (SOP Bab 4), in order. Publishing and
 * Evaluation need an approval first (see ContentItem).
 */
enum ContentStage: string implements HasColor, HasLabel
{
    case Planning = 'planning';
    case Brief = 'brief';
    case Production = 'production';
    case Editing = 'editing';
    case Approval = 'approval';
    case Publishing = 'publishing';
    case Evaluation = 'evaluation';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planning => 'Planning',
            self::Brief => 'Content Brief',
            self::Production => 'Produksi',
            self::Editing => 'Editing & QC',
            self::Approval => 'Approval',
            self::Publishing => 'Publishing',
            self::Evaluation => 'Monitoring & Evaluasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planning, self::Brief => 'gray',
            self::Production, self::Editing => 'info',
            self::Approval => 'warning',
            self::Publishing => 'primary',
            self::Evaluation => 'success',
        };
    }

    public function needsApproval(): bool
    {
        return in_array($this, [self::Publishing, self::Evaluation], true);
    }

    /** Stages a PIC (creator, designer) may move their own item between. */
    public function isProduction(): bool
    {
        return in_array($this, [self::Planning, self::Brief, self::Production, self::Editing, self::Approval], true);
    }
}
