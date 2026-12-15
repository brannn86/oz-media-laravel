<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The Digital team's workflow (SOP Tim Digital Bab 4 and 12-1), in order. Approval is only
 * reached through Quality Control; Publishing and Evaluation need an approval (see ContentItem).
 */
enum ContentStage: string implements HasColor, HasLabel
{
    case Planning = 'planning';
    case Brief = 'brief';
    case Production = 'production';
    case Editing = 'editing';
    case Qc = 'qc';
    case Approval = 'approval';
    case Publishing = 'publishing';
    case Evaluation = 'evaluation';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planning => 'Planning',
            self::Brief => 'Content Brief',
            self::Production => 'Produksi',
            self::Editing => 'Editing',
            self::Qc => 'Quality Control',
            self::Approval => 'Approval',
            self::Publishing => 'Publishing',
            self::Evaluation => 'Monitoring & Evaluasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planning, self::Brief => 'gray',
            self::Production, self::Editing, self::Qc => 'info',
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
        return in_array($this, [self::Planning, self::Brief, self::Production, self::Editing, self::Qc, self::Approval], true);
    }
}
