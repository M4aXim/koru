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
 * What a reader can see: a forum that passes forums() and whose ancestors all do too, and that ForumPolicy lets them
 * view, a published topic in such a forum, and a published post in such a topic. ForumModel::findReadable(),
 * TopicModel::findForReading() and PostModel::findForPermalink() build that chain, each on the one before.
 */
final class Readable
{
    /**
     * Limits the query to published, undeleted posts or topics, as `$alias`. This part doesn't depend on who reads, so
     * the Recounter counts by it too: per-group access belongs to ForumPolicy, never here.
     */
    public static function published(BaseBuilder $query, string $alias): BaseBuilder
    {
        return $query->where("{$alias}.visibility", 'published')->where("{$alias}.deleted_at", null);
    }

    /**
     * Limits the query to undeleted forums, as `$alias`. A forum's ancestors must pass too. ForumModel then leaves out
     * those the reader's groups can't view.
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
}
