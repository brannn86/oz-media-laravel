<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AnnouncementFactory;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Site-wide popup. The newest active one is shown once per browser; the
 * browser remembers the id it closed, so a new announcement shows again.
 *
 * @property int $id
 * @property string $title
 * @property string|null $body
 * @property bool $show_login_button
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['title', 'body', 'show_login_button', 'is_active'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    private const CACHE_KEY = 'announcement:current';

    protected function casts(): array
    {
        return [
            'show_login_button' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * The popup payload for every public page, or null when there is none.
     *
     * @return array{id: int, title: string, body: string|null, show_login_button: bool}|null
     */
    public static function current(): ?array
    {
        // Cached as false when empty: remember() would re-query a null on every request.
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $announcement = self::query()->where('is_active', true)->latest('id')->first();

            return $announcement ? [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => filled($announcement->body) ? RichContentRenderer::make($announcement->body)->toHtml() : null,
                'show_login_button' => $announcement->show_login_button,
            ] : false;
        }) ?: null;
    }
}
