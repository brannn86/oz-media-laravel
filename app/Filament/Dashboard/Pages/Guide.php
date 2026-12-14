<?php

namespace App\Filament\Dashboard\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * The user guide, from docs/dashboard/panduan-pengguna.md, so the team reads it where they work.
 */
class Guide extends Page
{
    public const FILE = 'docs/dashboard/panduan-pengguna.md';

    protected string $view = 'filament.dashboard.pages.guide';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Panduan';

    protected static ?string $title = 'Panduan';

    protected static ?string $slug = 'panduan';

    protected static ?int $navigationSort = 99;

    public function html(): string
    {
        // The file's own H1 repeats the page title.
        $markdown = preg_replace('/^# .*\R/', '', file_get_contents(base_path(self::FILE)), 1);

        return Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
