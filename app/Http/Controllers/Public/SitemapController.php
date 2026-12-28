<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Station;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * sitemap.xml and robots.txt for search engines.
 *
 * The sitemap lists every public page of the active stations (a basic
 * station only has its player and privacy pages), published articles and
 * event pages. Cached per host for an hour: new articles show up within it.
 */
class SitemapController extends Controller
{
    public function sitemap(Request $request): Response
    {
        $xml = Cache::remember('sitemap:'.$request->getHost(), 3600, fn (): string => '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .collect($this->pages())->map(fn (array $page): string => '<url><loc>'.e($page[0]).'</loc>'
                .($page[1] ? '<lastmod>'.$page[1]->toAtomString().'</lastmod>' : '')
                .'</url>')->implode('')
            .'</urlset>');

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * The main site points crawlers at the sitemap; the admin and studio
     * domains have nothing to index.
     */
    public function robots(Request $request): Response
    {
        $main = config('oz.domains.main');

        $body = $main === null || $request->getHost() === $main
            ? "User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @return list<array{0: string, 1: CarbonInterface|null}> URL and when it last changed
     */
    private function pages(): array
    {
        $pages = [[route('home'), null]];

        foreach (Station::query()->active()->orderBy('id')->get() as $station) {
            $at = fn (string $name, array $parameters = []): string => route("station.{$name}", ['station' => $station->slug, ...$parameters]);

            $pages[] = [$at('home'), null];
            $pages[] = [$at('privacy'), null];

            if ($station->isBasic()) {
                continue;
            }

            foreach (['programs', 'announcers', 'chart', 'events', 'news.index', 'about'] as $name) {
                $pages[] = [$at($name), null];
            }

            if ($station->rewards_page_enabled) {
                $pages[] = [$at('rewards'), null];
            }

            foreach ($station->posts()->published()->latest('published_at')->get(['slug', 'published_at', 'updated_at']) as $post) {
                $pages[] = [$at('news.show', ['slug' => $post->slug]), $post->updated_at->max($post->published_at)];
            }

            foreach ($station->events()->latest('start_date')->get(['slug', 'updated_at']) as $event) {
                $pages[] = [$at('events.show', ['slug' => $event->slug]), $event->updated_at];
            }

            if ($station->about_cards_enabled) {
                foreach ($station->aboutCards()->active()->ordered()->get(['slug', 'updated_at']) as $card) {
                    $pages[] = [$at('about.show', ['slug' => $card->slug]), $card->updated_at];
                }
            }
        }

        return $pages;
    }
}
