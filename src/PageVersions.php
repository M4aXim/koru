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
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;

/**
 * Tells whether a cached page still shows what is in the database. Koru's models give the pages that a write changes a
 * new version, in `koru_page_versions`. Code that writes to the tables without them calls topicsChanged() or
 * everythingChanged() itself, in the same transaction.
 */
class PageVersions
{
    /**
     * The scope of the pages that list topics or forums.
     */
    public const string LISTS = 'lists';

    /**
     * The scope of what every page shows: the forums, who can see them, and the tags.
     */
    private const string EVERYTHING = 'everything';

    private const string TABLE = 'koru_page_versions';

    /**
     * A version in the cache, so that clearing the cache also gives every page a new one. Browsers and proxies would
     * otherwise keep their copies after a change Koru can't see, such as a new theme.
     */
    private const string CACHE_KEY = 'koru_pages';

    public function __construct(private readonly BaseConnection $db, private readonly CacheInterface $cache)
    {
    }

    public static function topic(int $id): string
    {
        return "topic:{$id}";
    }

    /**
     * The version of a page, by its scope: LISTS or topic(). Costs one query, by primary key.
     */
    public function of(string $scope): PageVersion
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        if (! is_array($cached)) {
            $cached = [bin2hex(random_bytes(8)), Time::now()->getTimestamp()];
            $this->cache->save(self::CACHE_KEY, $cached, 0);
        }

        $rows = $this->db->table(self::TABLE)->whereIn('scope', [self::EVERYTHING, $scope])->orderBy('scope')->get()->getResultArray();

        return new PageVersion(
            md5(implode(' ', [$cached[0], ...array_column($rows, 'version')])),
            // Empty in a row that only new posts have changed, which is the same as no row.
            md5(implode(' ', array_diff([$cached[0], ...array_column($rows, 'withdrawn')], ['']))),
            max([(int) $cached[1], ...array_map(intval(...), array_column($rows, 'changed_at'))]),
        );
    }

    /**
     * The version of what every page shows. Unlike a page's, it's the same on every web server.
     */
    public function ofEverything(): string
    {
        return (string) $this->db->table(self::TABLE)->where('scope', self::EVERYTHING)->get()->getRow('version');
    }

    /**
     * Gives the topics' pages and the lists a new version. Older copies of the lists may still be shown for a moment, or
     * as long as pressure mode lasts: withdrawing them would close the forum's home to guests with every moderated topic.
     *
     * @param list<int|string> $ids
     * @param bool             $added whether the topics only got new posts. Older copies of their pages may then still
     *                                be shown too; otherwise they may hold something that was removed.
     */
    public function topicsChanged(array $ids, bool $added = false): void
    {
        $ids = array_unique(array_map(intval(...), $ids));
        // In the same order everywhere, so that two writes at once can't each wait for the other's row.
        sort($ids);

        if ($ids !== []) {
            $this->change(array_map(self::topic(...), $ids), ! $added);
        }

        $this->change([self::LISTS], false);
    }

    /**
     * Gives every page a new version, after which no older copy is shown.
     */
    public function everythingChanged(): void
    {
        $this->change([self::EVERYTHING], true);
    }

    /**
     * @param list<string> $scopes
     */
    private function change(array $scopes, bool $withdraw): void
    {
        // Random, so that it never depends on what another request read.
        $version = bin2hex(random_bytes(8));
        $row     = ['version' => $version, 'changed_at' => Time::now()->getTimestamp()] + ($withdraw ? ['withdrawn' => $version] : []);

        $this->db->table(self::TABLE)->onConstraint('scope')->upsertBatch(
            array_map(static fn (string $scope): array => ['scope' => $scope] + $row, $scopes),
        );
    }
}
