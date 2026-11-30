<?php

namespace App\Console\Commands;

use App\Enums\PostCategory;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\Station;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * One-off migration of OZ News from the old Payload CMS: published articles
 * from its public REST API, drafts from a JSON export (--file). Slugs are
 * kept, so old article links still work.
 * Safe to run again: an article whose slug already exists is skipped.
 */
class ImportCmsNews extends Command
{
    protected $signature = 'oz:import-cms-news
        {--cms=https://cms.ozmedianet.com : Payload CMS address}
        {--station=oz-bandung : Station the articles belong to}
        {--file= : Read articles from this JSON file (same shape as the API docs) instead of the CMS}';

    protected $description = 'Import published OZ News articles and their images from the old Payload CMS';

    public function handle(): int
    {
        $station = Station::query()->where('slug', $this->option('station'))->first();

        if ($station === null) {
            $this->components->error("No station \"{$this->option('station')}\".");

            return self::FAILURE;
        }

        $created = $skipped = $imageFailures = 0;
        $page = 1;

        do {
            // The public API only serves published articles; drafts come exported from the CMS database.
            $response = $this->option('file')
                ? ['docs' => json_decode((string) file_get_contents(base_path((string) $this->option('file'))), true, flags: JSON_THROW_ON_ERROR)]
                : Http::timeout(30)->acceptJson()->get(rtrim((string) $this->option('cms'), '/').'/api/news', ['limit' => 100, 'depth' => 1, 'page' => $page, 'sort' => 'publishedAt'])
                    ->throw()
                    ->json();

            foreach ($response['docs'] ?? [] as $doc) {
                if ($station->posts()->where('slug', $doc['slug'])->exists()) {
                    $skipped++;

                    continue;
                }

                $draft = ($doc['_status'] ?? 'published') === 'draft';
                $post = new Post;
                $post->forceFill([
                    'station_id' => $station->id,
                    'author_id' => filled($doc['authorName'] ?? null) ? User::query()->where('name', $doc['authorName'])->value('id') : null,
                    'title' => $doc['title'],
                    'slug' => $doc['slug'],
                    // The old CMS had Health; the new site files it under Science.
                    'category' => PostCategory::tryFrom($doc['category'] === 'health' ? 'science' : (string) $doc['category']),
                    'excerpt' => $doc['summary'] ?? null,
                    'body' => $doc['bodyHtml'] ?? '',
                    'image_caption' => $doc['image']['alt'] ?? null,
                    // shortcut: the old CMS had no image credit, so the source stands in; editors must add one when they next edit.
                    'image_credit' => isset($doc['image']) ? ($doc['sourceName'] ?? null) : null,
                    'status' => $draft ? PostStatus::Draft : PostStatus::Published,
                    // A draft's old CMS date is stale; left empty, publishing stamps it with the real time.
                    'published_at' => $draft ? null : $this->localTime($doc['publishedAt'] ?? $doc['createdAt']),
                    'source_name' => $doc['sourceName'] ?? null,
                    'source_url' => $doc['sourceUrl'] ?? null,
                    'created_at' => $this->localTime($doc['createdAt']),
                    'updated_at' => $this->localTime($doc['updatedAt']),
                ])->save();

                if (filled($doc['image']['url'] ?? null)) {
                    try {
                        $post->addMediaFromUrl($doc['image']['url'])->toMediaCollection('featured');
                    } catch (Throwable $e) {
                        $imageFailures++;
                        $this->components->warn("{$doc['slug']}: image not copied ({$e->getMessage()})");
                    }
                }

                $created++;
            }

            $page++;
        } while ($response['hasNextPage'] ?? false);

        $this->components->info("Imported {$created} articles, skipped {$skipped}, {$imageFailures} images failed.");

        return self::SUCCESS;
    }

    /**
     * The CMS sends UTC; Eloquent stores a date's wall time as-is, so convert to WIB first.
     */
    public static function localTime(string $time): Carbon
    {
        return Carbon::parse($time)->setTimezone(config('app.timezone'));
    }
}
