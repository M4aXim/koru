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

namespace Koru\Policies;

use CodeIgniter\Cache\CacheInterface;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;

/**
 * Which Shield groups may view, start topics in and reply in each forum, from `koru_forum_access`.
 */
class ForumAccess
{
    public const ABILITIES = ['view', 'start', 'reply'];

    /**
     * The group name that stands for everyone, guests included.
     */
    public const EVERYONE = '*';

    private const VERSION_KEY = 'koru_access_version';

    /**
     * Seconds that restrictions stay cached, so a change made behind Koru's back, such as by an import, still shows.
     */
    private const TTL = 300;

    /**
     * The restrictions this request has read. See restrictions().
     *
     * @var array<int, non-empty-list<array{view: list<string>, start: list<string>, reply: list<string>}>>|null
     */
    private ?array $lines = null;

    public function __construct(private readonly BaseConnection $db, private readonly CacheInterface $cache)
    {
    }

    /**
     * Whether the user, or a guest when null, may do this in the forum. The closest forum with a restriction decides,
     * from the forum up through its parents, and a group it doesn't name gets nothing. With none, everyone may.
     * Nobody may do anything in a forum they can't view, or that is under one they can't view.
     *
     * @param 'reply'|'start'|'view' $ability
     */
    public function allows(?User $user, string $ability, int $forumId): bool
    {
        $line = $this->restrictions()[$forumId] ?? [];

        foreach ($line as $restriction) {
            if (! $this->includes($restriction['view'], $user)) {
                return false;
            }
        }

        return $line === [] || $this->includes(end($line)[$ability], $user);
    }

    /**
     * The forum's own restriction, as save() takes it, or null when it has none and inherits.
     *
     * @return array<string, list<string>>|null abilities by group name
     */
    public function groupsOf(int $forumId): ?array
    {
        $groups = [];

        foreach ($this->db->table('koru_forum_access')->where('forum_id', $forumId)->get()->getResultArray() as $row) {
            $groups[$row['group']] = self::abilitiesIn($row);
        }

        return $groups === [] ? null : $groups;
    }

    /**
     * Restricts a forum to the groups named, each with what it may do, or with null removes its own restriction so
     * that it inherits again.
     *
     * @param array<string, list<string>>|null $groups abilities by group name
     */
    public function save(int $forumId, ?array $groups): void
    {
        $rows = [];

        // The row for everyone is always there, so a forum restricted to nobody still has one and isn't public.
        foreach ($groups === null ? [] : $groups + [self::EVERYONE => []] as $group => $abilities) {
            $row = ['forum_id' => $forumId, 'group' => (string) $group];

            foreach (self::ABILITIES as $ability) {
                $row["can_{$ability}"] = (int) in_array($ability, $abilities, true);
            }

            $rows[] = $row;
        }

        // A failed insert must throw and undo the delete, or the forum would be left public.
        $this->db->transException(true)->transStart();
        $this->db->table('koru_forum_access')->where('forum_id', $forumId)->delete();

        if ($rows !== []) {
            $this->db->table('koru_forum_access')->insertBatch($rows);
        }

        $this->db->transComplete();
        $this->clear();
    }

    /**
     * Forgets the cached restrictions. Call it after access, or a forum's place in the tree, has changed.
     */
    public function clear(): void
    {
        $this->lines = null;
        $this->cache->delete(self::VERSION_KEY);
    }

    /**
     * What a row of `koru_forum_access` grants its group.
     *
     * @param array<string, int|string> $row
     *
     * @return list<string>
     */
    private static function abilitiesIn(array $row): array
    {
        return array_values(array_filter(self::ABILITIES, static fn (string $ability): bool => (int) $row["can_{$ability}"] === 1));
    }

    /**
     * @param list<string> $groups
     */
    private function includes(array $groups, ?User $user): bool
    {
        return in_array(self::EVERYONE, $groups, true) || ($user instanceof User && $user->inGroup(...$groups));
    }

    /**
     * The restrictions on each forum that has any: its ancestors' from the top level down, then its own. Each is the
     * groups that may do each ability.
     *
     * They're cached under a version that clear() drops. A request that read the rows just before a change caches them
     * under the old version, which nothing reads again.
     *
     * @return array<int, non-empty-list<array{view: list<string>, start: list<string>, reply: list<string>}>>
     */
    private function restrictions(): array
    {
        if ($this->lines !== null) {
            return $this->lines;
        }

        $version = $this->cache->get(self::VERSION_KEY);

        if (! is_string($version)) {
            $version = bin2hex(random_bytes(8));
            $this->cache->save(self::VERSION_KEY, $version, 0);
        }

        $lines = $this->cache->get("koru_access_{$version}");

        if (! is_array($lines)) {
            $lines = $this->load();
            $this->cache->save("koru_access_{$version}", $lines, self::TTL);
        }

        return $this->lines = $lines;
    }

    /**
     * @return array<int, non-empty-list<array{view: list<string>, start: list<string>, reply: list<string>}>>
     */
    private function load(): array
    {
        $own = [];

        foreach ($this->db->table('koru_forum_access')->get()->getResultArray() as $row) {
            $own[$row['forum_id']] ??= ['view' => [], 'start' => [], 'reply' => []];

            foreach (self::abilitiesIn($row) as $ability) {
                $own[$row['forum_id']][$ability][] = (string) $row['group'];
            }
        }

        if ($own === []) {
            return [];
        }

        // Deleted forums too, so that a restriction isn't lost with the forum between.
        $parents = array_column($this->db->table('koru_forums')->select('id, parent_id')->get()->getResultArray(), 'parent_id', 'id');
        $lines   = [];

        foreach (array_keys($parents) as $id) {
            $seen = [];

            // An import might leave forums in a loop.
            for ($at = $id; $at !== null && ! isset($seen[$at]); $at = $parents[$at] ?? null) {
                $seen[$at] = true;

                if (isset($own[$at])) {
                    $lines[$id] = [$own[$at], ...$lines[$id] ?? []];
                }
            }
        }

        return $lines;
    }
}
