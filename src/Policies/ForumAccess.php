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
use CodeIgniter\Database\Exceptions\DatabaseException;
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

    private const string VERSION_KEY = 'koru_access_version';

    /**
     * Seconds that restrictions stay cached, so a change made behind Koru's back, such as by an import, still shows.
     */
    private const int TTL = 300;

    /**
     * The restrictions this request has read. See restrictions().
     *
     * @var array<int, list<array<string, list<string>>>>|null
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
        // A forum the cache doesn't know is newer than the cache. Taking it for an unrestricted one would open it.
        if (! isset($this->restrictions()[$forumId])) {
            $this->forget();
        }

        $line = $this->restrictions()[$forumId] ?? null;

        if ($line === null) {
            return false;
        }

        foreach ($line as $restriction) {
            if (! self::grants($restriction, 'view', $user)) {
                return false;
            }
        }

        return $line === [] || self::grants(end($line), $ability, $user);
    }

    /**
     * The forum's own restriction, as save() takes it, or null when it has none and inherits.
     *
     * @return array<string, list<string>>|null abilities by group name
     */
    public function groupsOf(int $forumId): ?array
    {
        return $this->ownRestrictions()[$forumId] ?? null;
    }

    /**
     * Restricts a forum to the groups named, each with what it may do, or with null removes its own restriction so
     * that it inherits again.
     *
     * @param array<string, list<string>>|null $groups abilities by group name
     *
     * @throws DatabaseException when the save failed, and the forum's access is as it was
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

        // A failed insert must undo the delete, or the forum would be left public.
        $this->db->transStart();
        $this->db->table('koru_forum_access')->where('forum_id', $forumId)->delete();

        if ($rows !== []) {
            $this->db->table('koru_forum_access')->insertBatch($rows);
        }

        if (! $this->db->transComplete()) {
            throw new DatabaseException("The access of forum {$forumId} was not saved.");
        }

        $this->clear();
    }

    /**
     * Forgets the cached restrictions, and the cached pages built under them. Call it after access, or a forum's place
     * in the tree, has changed. save() and ForumModel do, but inside a transaction of the caller's, call it again after
     * the commit: until then another request can cache the old rows.
     */
    public function clear(): void
    {
        // In this order, so that no page with the new version is built under the old restrictions.
        $this->forget();
        service('pageVersions')->everythingChanged();
    }

    private function forget(): void
    {
        $this->lines = null;
        $version     = $this->cache->get(self::VERSION_KEY);
        $this->cache->delete(self::VERSION_KEY);

        // Nothing reads the old version again, and the file cache only removes what is read after it expires.
        if (is_string($version)) {
            $this->cache->delete("koru_access_{$version}");
        }
    }

    /**
     * Whether the restriction lets any of the user's groups, or everyone, do this.
     *
     * @param array<string, list<string>> $restriction abilities by group name
     */
    private static function grants(array $restriction, string $ability, ?User $user): bool
    {
        return array_any($restriction, static fn (array $abilities, int|string $group): bool => in_array($ability, $abilities, true)
            && ($group === self::EVERYONE || ($user instanceof User && $user->inGroup((string) $group))));
    }

    /**
     * The restrictions on each forum: its ancestors' from the top level down, then its own. None for an open forum.
     *
     * They're cached under a version that clear() drops. A request that read the rows just before a change caches them
     * under the old version, which nothing reads again.
     *
     * @return array<int, list<array<string, list<string>>>>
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
     * Each restricted forum's own restriction, by forum ID, as abilities by group name.
     *
     * @return array<int, array<string, list<string>>>
     */
    private function ownRestrictions(): array
    {
        $own = [];

        foreach ($this->db->table('koru_forum_access')->get()->getResultArray() as $row) {
            $own[(int) $row['forum_id']][(string) $row['group']] = array_values(
                array_filter(self::ABILITIES, static fn (string $ability): bool => (int) $row["can_{$ability}"] === 1),
            );
        }

        return $own;
    }

    /**
     * @return array<int, list<array<string, list<string>>>>
     */
    private function load(): array
    {
        $own = $this->ownRestrictions();

        // By `parent_id`, since an import might leave `path` stale, and with deleted forums, so no restriction is lost.
        $parents = array_column($this->db->table('koru_forums')->select('id, parent_id')->get()->getResultArray(), 'parent_id', 'id');
        $lines   = [];

        foreach (array_keys($parents) as $id) {
            $lines[$id] = [];
            $seen       = [];

            // An import might leave forums in a loop.
            for ($at = $id; $at !== null && ! isset($seen[$at]); $at = $parents[$at] ?? null) {
                $seen[$at] = true;

                if (isset($own[$at])) {
                    $lines[$id] = [$own[$at], ...$lines[$id]];
                }
            }
        }

        return $lines;
    }
}
