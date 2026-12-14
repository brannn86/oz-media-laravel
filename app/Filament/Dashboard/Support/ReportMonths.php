<?php

namespace App\Filament\Dashboard\Support;

/**
 * Month choices for reports and figures: this month and the 12 before, newest first.
 */
final class ReportMonths
{
    /**
     * @return array<string, string> 'Y-m-01' => 'Desember 2026'
     */
    public static function options(): array
    {
        return collect(range(0, 12))
            ->mapWithKeys(fn (int $back): array => [
                now()->startOfMonth()->subMonths($back)->format('Y-m-d') => now()->startOfMonth()->subMonths($back)->locale('id')->translatedFormat('F Y'),
            ])
            ->all();
    }

    /** Reports are usually written for the month that just ended. */
    public static function lastMonth(): string
    {
        return now()->startOfMonth()->subMonth()->format('Y-m-d');
    }
}
