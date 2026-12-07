<?php

declare(strict_types=1);

namespace App\Domains\Web\Actions;

use App\Domains\Geography\Models\City;
use App\Domains\Web\Enums\IndexSection;
use App\Domains\Web\Enums\ShareKind;
use App\Domains\Web\Support\ActiveCity;
use App\Domains\Web\Support\PublishedListings;
use App\Domains\Web\Support\ShareLinks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * `sitemap.xml` (step 4.0): the home page, every index page that has something on it, and the
 * share page of every published listing, the newest first. Built by a scheduled job and kept in
 * the cache; a request never waits for more than the first build.
 */
final readonly class BuildSitemap
{
    public const string CACHE_KEY = 'web:sitemap';

    public function handle(): string
    {
        $xml = $this->render($this->urls());

        Cache::forever(self::CACHE_KEY, $xml);

        return $xml;
    }

    public function cached(): string
    {
        $xml = Cache::get(self::CACHE_KEY);

        return is_string($xml) ? $xml : $this->handle();
    }

    /**
     * @return list<array{loc: string, lastmod: string|null}>
     */
    private function urls(): array
    {
        $urls = [['loc' => ShareLinks::home(), 'lastmod' => null]];
        $city = ActiveCity::find();

        if ($city instanceof City) {
            $districts = $city->districts()->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');

            foreach (IndexSection::cases() as $section) {
                $urls[] = ['loc' => ShareLinks::index($section), 'lastmod' => null];

                // A district's page is named only when it lists something: no empty pages for crawlers.
                $used = PublishedListings::in($section)->setEagerLoads([])->where('city_id', $city->id)->toBase()
                    ->select('district_id')->distinct()->pluck('district_id');

                foreach ($districts as $id => $district) {
                    if ($used->contains($id)) {
                        $urls[] = ['loc' => ShareLinks::index($section, $district->slug), 'lastmod' => null];
                    }
                }
            }
        }

        $limit = Config::integer('awez.web.sitemap_listings_per_kind');

        foreach (ShareKind::cases() as $kind) {
            $rows = PublishedListings::of($kind)->setEagerLoads([])->toBase()
                ->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get(['id', 'updated_at']);

            foreach ($rows as $row) {
                if (! is_string($row->id)) {
                    continue;
                }

                $urls[] = [
                    'loc' => ShareLinks::page($kind, $row->id),
                    // The day of its last change, as PostgreSQL prints a timestamp.
                    'lastmod' => is_string($row->updated_at) ? substr($row->updated_at, 0, 10) : null,
                ];
            }
        }

        return $urls;
    }

    /**
     * @param  list<array{loc: string, lastmod: string|null}>  $urls
     */
    private function render(array $urls): string
    {
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($urls as $url) {
            $lines[] = '  <url><loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
                .($url['lastmod'] === null ? '' : '<lastmod>'.$url['lastmod'].'</lastmod>').'</url>';
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines)."\n";
    }
}
