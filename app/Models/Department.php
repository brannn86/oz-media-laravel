<?php

namespace App\Models;

use App\Enums\ContentPlatform;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A team on the dashboard (Digital now; Marketing & Sales and On Air later).
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property array<string, mixed>|null $settings Set by the Head on "Target & Kalender"; null = the SOP's starting values.
 */
#[Fillable(['name', 'slug', 'settings'])]
class Department extends Model
{
    public const DIGITAL = 'digital';

    /** Weekly editorial themes, SOP Tim Digital "Contoh Kalender Konten Mingguan", Monday = 1. */
    public const DAY_THEMES = [
        1 => ['title' => 'Music Monday', 'description' => 'Music playlist, rekomendasi lagu, dan informasi artis'],
        2 => ['title' => 'Lifestyle & Trends', 'description' => 'Topik anak muda, tren, karier, dan gaya hidup'],
        3 => ['title' => 'OZ On Air', 'description' => 'Potongan siaran, penyiar, dan momen studio'],
        4 => ['title' => 'Community & Kampus', 'description' => 'Cerita komunitas, kampus, dan kolaborasi'],
        5 => ['title' => 'Weekend Preview', 'description' => 'Agenda akhir pekan, event, dan hiburan'],
        6 => ['title' => '', 'description' => 'Aktivitas lapangan, event, dan interaksi audiens'],
        7 => ['title' => 'Weekly Recap', 'description' => 'Konten terbaik, rangkuman, dan teaser minggu berikutnya'],
    ];

    /** Production SOP 12-4: average versions per production, starting value. */
    public const VERSIONS_TARGET = 5;

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    /** The user's department, else Digital (the only one so far). */
    public static function current(): self
    {
        return auth()->user()?->departments()->first()
            ?? self::query()->where('slug', self::DIGITAL)->firstOrFail();
    }

    /**
     * The Head's target for a platform, else the SOP's starting one; null = no target.
     *
     * @return array{min: int, max: int, period: 'week'|'month'}|null
     */
    public function platformTarget(ContentPlatform $platform): ?array
    {
        $targets = $this->settings['targets'] ?? [];

        if (! array_key_exists($platform->value, $targets)) {
            $target = $platform->target();

            return $target ? ['min' => $target['min'], 'max' => $target['max'], 'period' => $target['period']] : null;
        }

        $target = $targets[$platform->value];

        return filled($target['min'] ?? null) ? [
            'min' => (int) $target['min'],
            'max' => max((int) $target['min'], (int) ($target['max'] ?? $target['min'])),
            'period' => ($target['period'] ?? 'week') === 'month' ? 'month' : 'week',
        ] : null;
    }

    public function versionsTarget(): int
    {
        return (int) ($this->settings['versions_target'] ?? self::VERSIONS_TARGET);
    }

    /**
     * Theme of each weekday, Monday = 1.
     *
     * @return array<int, array{title: string, description: string}>
     */
    public function dayThemes(): array
    {
        $themes = $this->settings['day_themes'] ?? [];

        return collect(self::DAY_THEMES)
            ->map(fn (array $default, int $day): array => [
                'title' => (string) ($themes[$day]['title'] ?? $default['title']),
                'description' => (string) ($themes[$day]['description'] ?? $default['description']),
            ])
            ->all();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return HasMany<ContentItem, $this>
     */
    public function contentItems(): HasMany
    {
        return $this->hasMany(ContentItem::class);
    }
}
