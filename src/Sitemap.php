<?php

declare(strict_types=1);

/**
 * This file is part of Koru.
 *
 * (c) Lonnie Ezell <lonnieje@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Koru;

use CodeIgniter\Cache\CacheInterface;
use CodeIgniter\I18n\Time;

/**
 * The topics guests can read, for search engines: an index of sitemaps, each with the topics of a fixed range of IDs.
 * So a topic stays in the same sitemap, and a crawler refetches only those whose `lastmod` changed.
 */
class Sitemap
{
    /**
     * How many topic IDs a sitemap covers. With slugs of ordinary length it fits in the 1 MB that Memcached takes.
     */
    private const int IDS_PER_PAGE = 2000;

    /**
     * Seconds a sitemap stays cached. A topic hidden since then is listed until it expires.
     */
    private const int TTL = HOUR;

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    /**
     * The index, as XML.
     */
    public function index(): string
    {
        return $this->cached('index', static function (array $forums): string {
            $entries = [];

            foreach (model('TopicModel')->latestByRange($forums, self::IDS_PER_PAGE) as $page => $latest) {
                $entries[] = self::entry('sitemap', url_to('koru-sitemap-page', $page), $latest);
            }

            return self::document('sitemapindex', $entries);
        });
    }

    /**
     * Sitemap `$page`, as XML, or null when it has no topics.
     */
    public function page(int $page): ?string
    {
        return $this->cached((string) $page, static function (array $forums) use ($page): ?string {
            $entries = [];

            foreach (model('TopicModel')->inRange($forums, $page, self::IDS_PER_PAGE) as $topic) {
                $entries[] = self::entry('url', $topic->link(), $topic->last_posted_at);
            }

            return $entries === [] ? null : self::document('urlset', $entries);
        });
    }

    /**
     * What `$build` makes of the IDs of the forums guests can read, or its cached copy. The copy is kept by those IDs,
     * so a forum leaves as soon as it's restricted.
     *
     * @param callable(list<int>): (string|null) $build
     */
    private function cached(string $name, callable $build): ?string
    {
        $forums = model('ForumModel')->guestForumIds();
        // By the site's address too, as a site can answer on several.
        $key = 'koru_sitemap_' . md5(implode(' ', [url_to('koru-home'), $name, ...$forums]));
        $xml = $this->cache->get($key);

        if (is_string($xml)) {
            return $xml;
        }

        $xml = $build($forums);

        if ($xml !== null) {
            $this->cache->save($key, $xml, self::TTL);
        }

        return $xml;
    }

    private static function entry(string $element, string $url, Time $changed): string
    {
        return "<{$element}><loc>" . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES) . '</loc><lastmod>' . $changed->format(DATE_ATOM) . "</lastmod></{$element}>\n";
    }

    /**
     * @param list<string> $entries
     */
    private static function document(string $root, array $entries): string
    {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<{$root} xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n" . implode('', $entries) . "</{$root}>\n";
    }
}
