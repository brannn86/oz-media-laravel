<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Station;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * One-off migration of the old Payload CMS "on-ground activities" into events
 * (public REST API, so published ones only). Events here are simpler: the
 * category, gallery, lineup, partners, hosts and recap video are not carried
 * over. Safe to run again: an event whose slug already exists is skipped.
 */
class ImportCmsActivities extends Command
{
    protected $signature = 'oz:import-cms-activities
        {--cms=https://cms.ozmedianet.com : Payload CMS address}
        {--station=oz-bandung : Station the events belong to}';

    protected $description = 'Import published on-ground activities and their cover photos from the old Payload CMS as events';

    public function handle(): int
    {
        $station = Station::query()->where('slug', $this->option('station'))->first();

        if ($station === null) {
            $this->components->error("No station \"{$this->option('station')}\".");

            return self::FAILURE;
        }

        $docs = Http::timeout(30)->acceptJson()
            ->get(rtrim((string) $this->option('cms'), '/').'/api/activities', ['limit' => 100, 'depth' => 1])
            ->throw()
            ->json('docs', []);

        $created = $skipped = $imageFailures = 0;

        foreach ($docs as $doc) {
            if ($station->events()->where('slug', $doc['slug'])->exists()) {
                $skipped++;

                continue;
            }

            $summary = filled($doc['summary'] ?? null) ? '<p>'.e($doc['summary']).'</p>' : '';

            $event = new Event;
            $event->forceFill([
                'station_id' => $station->id,
                'title' => $doc['title'],
                'slug' => $doc['slug'],
                'organizer_name' => $doc['organizer'] ?? null,
                'is_oz_event' => str_starts_with((string) ($doc['organizer'] ?? ''), 'OZ'),
                'location' => $doc['venue'] ?? null,
                'start_date' => ImportCmsNews::localTime($doc['startDate']),
                'end_date' => filled($doc['endDate'] ?? null) ? ImportCmsNews::localTime($doc['endDate']) : null,
                // Events have no separate summary, so it leads the description.
                'description' => $summary.($doc['bodyHtml'] ?? ''),
                'created_at' => ImportCmsNews::localTime($doc['createdAt']),
                'updated_at' => ImportCmsNews::localTime($doc['updatedAt']),
            ])->save();

            if (filled($doc['image']['url'] ?? null)) {
                try {
                    $event->addMediaFromUrl($doc['image']['url'])->toMediaCollection('poster');
                } catch (Throwable $e) {
                    $imageFailures++;
                    $this->components->warn("{$doc['slug']}: cover not copied ({$e->getMessage()})");
                }
            }

            $created++;
        }

        $this->components->info("Imported {$created} events, skipped {$skipped}, {$imageFailures} images failed.");

        return self::SUCCESS;
    }
}
