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

    public function __construct(private readonly BaseConnection $db)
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
     * @return array<int, non-empty-list<array{view: list<string>, start: list<string>, reply: list<string>}>>
     */
    private function restrictions(): array
    {
        $own = [];

        foreach ($this->db->table('koru_forum_access')->get()->getResultArray() as $row) {
            $own[$row['forum_id']] ??= ['view' => [], 'start' => [], 'reply' => []];

            foreach (self::ABILITIES as $ability) {
                if ((int) $row["can_{$ability}"] === 1) {
                    $own[$row['forum_id']][$ability][] = (string) $row['group'];
                }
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
