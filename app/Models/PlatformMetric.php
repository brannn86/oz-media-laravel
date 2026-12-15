<?php

namespace App\Models;

use App\Enums\MetricChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One account's figures for one month, entered by hand from the platform's insights.
 *
 * @property int $id
 * @property Carbon $month
 * @property MetricChannel $channel
 * @property int|null $followers
 * @property int|null $reach
 * @property int|null $impressions
 * @property int|null $engagement Interactions: likes, comments, shares, saves.
 * @property int|null $views
 * @property int|null $watch_time_minutes
 * @property string|null $notes
 * @property int|null $entered_by
 */
#[Fillable(['month', 'channel', 'followers', 'reach', 'impressions', 'engagement', 'views', 'watch_time_minutes', 'notes', 'entered_by'])]
class PlatformMetric extends Model
{
    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d', // serialized without a time zone shift, so forms get the same month back
            'channel' => MetricChannel::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (PlatformMetric $metric) => $metric->entered_by = auth()->id() ?? $metric->entered_by);
    }

    /**
     * Engagement rate per reach = interactions ÷ reach × 100% (SOP Tim Digital Bab 10-3).
     */
    public function engagementRate(): ?float
    {
        return $this->reach ? round($this->engagement / $this->reach * 100, 2) : null;
    }

    /** Average watch time = total watch time ÷ views (SOP Tim Digital Bab 10-3), in seconds. */
    public function averageWatchSeconds(): ?int
    {
        return $this->views && $this->watch_time_minutes !== null ? (int) round($this->watch_time_minutes * 60 / $this->views) : null;
    }
}
