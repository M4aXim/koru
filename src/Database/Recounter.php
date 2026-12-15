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

namespace Koru\Database;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * Rebuilds the counters and `last_*` pointers on topics, forums and member stats from the posts themselves.
 * Only published posts count; forums and members count them only in published topics. Each step resets the columns, then fills them from one grouped
 * query through the query builder's update-from-query, so every driver gets its own SQL and nothing is loaded
 * into PHP.
 */
class Recounter
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function run(): void
    {
        $this->db->transStart();
        $this->recountTopics();
        $this->recountForums();
        $this->recountMembers();
        $this->db->transComplete();
    }

    private function recountTopics(): void
    {
        $this->db->table('koru_topics')->update(['reply_count' => 0, 'first_post_id' => null, 'last_post_id' => null, 'last_poster_id' => null]);

        $this->fill('koru_topics', ['id', 'reply_count'], $this->livePosts('p')->select('p.topic_id AS id, COUNT(*) AS reply_count')
            ->where('p.position >', 1)->groupBy('p.topic_id'));

        $this->fill('koru_topics', ['id', 'first_post_id'], $this->db->table('koru_posts p')->select('p.topic_id AS id, p.id AS first_post_id')
            ->where('p.position', 1));

        $lastPositions = $this->livePosts('lp')->select('lp.topic_id, MAX(lp.position) AS position')->groupBy('lp.topic_id');

        $this->fill('koru_topics', ['id', 'last_post_id', 'last_poster_id', 'last_posted_at'], $this->db->newQuery()->fromSubquery($lastPositions, 'last')
            ->join('koru_posts p', 'p.topic_id = last.topic_id AND p.position = last.position')
            ->select('p.topic_id AS id, p.id AS last_post_id, p.user_id AS last_poster_id, p.created_at AS last_posted_at'));
    }

    private function recountForums(): void
    {
        $this->db->table('koru_forums')->update(['topic_count' => 0, 'post_count' => 0, 'last_post_id' => null, 'last_posted_at' => null]);

        $this->fill('koru_forums', ['id', 'topic_count'], $this->liveTopics('t')->select('t.forum_id AS id, COUNT(*) AS topic_count')->groupBy('t.forum_id'));

        $this->fill('koru_forums', ['id', 'post_count'], $this->liveTopics('t')->select('t.forum_id AS id, COUNT(*) AS post_count')
            ->join('koru_posts p', 'p.topic_id = t.id')
            ->where('p.visibility', 'published')->where('p.deleted_at', null)
            ->groupBy('t.forum_id'));

        // The latest topic in each forum; among topics last posted to at the same moment, the latest post wins.
        $latest = $this->liveTopics('lt')->select('lt.forum_id, MAX(lt.last_posted_at) AS last_posted_at')->groupBy('lt.forum_id');

        $this->fill('koru_forums', ['id', 'last_post_id', 'last_posted_at'], $this->db->newQuery()->fromSubquery($latest, 'latest')
            ->join('koru_topics t', 't.forum_id = latest.forum_id AND t.last_posted_at = latest.last_posted_at')
            ->where('t.visibility', 'published')->where('t.deleted_at', null)
            ->select('t.forum_id AS id, MAX(t.last_post_id) AS last_post_id, MAX(t.last_posted_at) AS last_posted_at')
            ->groupBy('t.forum_id'));
    }

    /**
     * Adds a stats row for each member who has posted, then recounts every row. The other columns, such as the
     * trust level, are kept.
     */
    private function recountMembers(): void
    {
        $existing = $this->db->table('koru_user_stats')->select('user_id');

        $this->db->table('koru_user_stats')->setQueryAsData(
            $this->db->table('koru_posts')->distinct()->select('user_id')->where('user_id IS NOT NULL')->whereNotIn('user_id', $existing),
            null,
            'user_id',
        )->insertBatch();

        $this->db->table('koru_user_stats')->update(['topic_count' => 0, 'post_count' => 0, 'last_posted_at' => null]);

        $this->fill('koru_user_stats', ['user_id', 'topic_count'], $this->liveTopics('t')->select('t.user_id, COUNT(*) AS topic_count')
            ->where('t.user_id IS NOT NULL')->groupBy('t.user_id'));

        $this->fill('koru_user_stats', ['user_id', 'post_count', 'last_posted_at'], $this->livePosts('p')
            ->select('p.user_id, COUNT(*) AS post_count, MAX(p.created_at) AS last_posted_at')
            ->join('koru_topics t', 't.id = p.topic_id')
            ->where('t.visibility', 'published')->where('t.deleted_at', null)
            ->where('p.user_id IS NOT NULL')
            ->groupBy('p.user_id'));
    }

    /**
     * Published, undeleted posts, as `$alias`.
     */
    private function livePosts(string $alias): BaseBuilder
    {
        return $this->db->table("koru_posts {$alias}")->where("{$alias}.visibility", 'published')->where("{$alias}.deleted_at", null);
    }

    /**
     * Published, undeleted topics, as `$alias`.
     */
    private function liveTopics(string $alias): BaseBuilder
    {
        return $this->db->table("koru_topics {$alias}")->where("{$alias}.visibility", 'published')->where("{$alias}.deleted_at", null);
    }

    /**
     * Sets the `$columns` that `$query` selects on the rows of `$table` whose first column matches. Naming the
     * columns spares the builder running the query once more just to learn them.
     *
     * @param non-empty-list<string> $columns the key column first, then the columns to set
     */
    private function fill(string $table, array $columns, BaseBuilder $query): void
    {
        $this->db->table($table)->setQueryAsData($query, null, $columns)->onConstraint($columns[0])->updateBatch();
    }
}
