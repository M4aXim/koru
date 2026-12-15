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

namespace Koru\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Koru\Entities\Forum;

/**
 * What a reader can see: a forum that isn't deleted and whose ancestors are all still there and not deleted, a
 * published and undeleted topic in such a forum, and a published and undeleted post in such a topic. Every read
 * query and the Recounter take the rule from here, so per-group access from `koru_forum_access` belongs here too.
 */
final class Readable
{
    /**
     * Limits the query to readable posts, as `$alias`. Their topic is the caller's to check.
     */
    public static function posts(BaseBuilder $query, string $alias): BaseBuilder
    {
        return self::published($query, $alias);
    }

    /**
     * Limits the query to readable topics, as `$alias`. Their forum is the caller's to check, with inLiveLine().
     */
    public static function topics(BaseBuilder $query, string $alias): BaseBuilder
    {
        return self::published($query, $alias);
    }

    /**
     * Limits the query to forums a reader can see on their own, as `$alias`. A forum's ancestors must pass too.
     */
    public static function forums(BaseBuilder $query, string $alias): BaseBuilder
    {
        return $query->where("{$alias}.deleted_at", null);
    }

    /**
     * Whether every forum above `$forum` is still there and passes forums(); a purged one counts as hidden. Costs a
     * query only for a nested forum.
     */
    public static function inLiveLine(BaseConnection $db, Forum $forum): bool
    {
        $ancestors = array_values(array_diff(array_filter(explode('/', (string) $forum->path)), [(string) $forum->id]));

        return $ancestors === []
            || self::forums($db->table('koru_forums f'), 'f')->whereIn('f.id', $ancestors)->countAllResults() === count($ancestors);
    }

    private static function published(BaseBuilder $query, string $alias): BaseBuilder
    {
        return $query->where("{$alias}.visibility", 'published')->where("{$alias}.deleted_at", null);
    }
}
