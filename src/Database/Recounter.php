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

use CodeIgniter\Database\BaseConnection;

/**
 * Rebuilds the counters and `last_*` pointers on topics, forums and member stats from the posts themselves.
 * Only published posts in published topics count. Each step is one UPDATE with correlated subqueries, which every
 * driver runs, so nothing is loaded into PHP.
 */
class Recounter
{
    /**
     * A published, undeleted row of the given table alias.
     */
    private const string LIVE = "%1\$s.visibility = 'published' AND %1\$s.deleted_at IS NULL";

    private readonly string $topics;
    private readonly string $posts;
    private readonly string $forums;
    private readonly string $stats;

    public function __construct(private readonly BaseConnection $db)
    {
        $this->topics = $db->prefixTable('koru_topics');
        $this->posts  = $db->prefixTable('koru_posts');
        $this->forums = $db->prefixTable('koru_forums');
        $this->stats  = $db->prefixTable('koru_user_stats');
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
        $post = static fn (string $column): string => "(SELECT p.{$column} FROM {posts} p WHERE p.topic_id = {topics}.id AND "
            . self::live('p') . ' ORDER BY p.position DESC LIMIT 1)';

        $this->update('UPDATE {topics} SET '
            . 'reply_count = (SELECT COUNT(*) FROM {posts} p WHERE p.topic_id = {topics}.id AND p.position > 1 AND ' . self::live('p') . '), '
            . 'first_post_id = (SELECT p.id FROM {posts} p WHERE p.topic_id = {topics}.id AND p.position = 1), '
            . 'last_post_id = ' . $post('id') . ', '
            . 'last_poster_id = ' . $post('user_id') . ', '
            . 'last_posted_at = COALESCE(' . $post('created_at') . ', last_posted_at)');
    }

    private function recountForums(): void
    {
        $latest = static fn (string $column): string => "(SELECT t.{$column} FROM {topics} t WHERE t.forum_id = {forums}.id AND "
            . self::live('t') . ' ORDER BY t.last_posted_at DESC, t.id DESC LIMIT 1)';

        $this->update('UPDATE {forums} SET '
            . 'topic_count = (SELECT COUNT(*) FROM {topics} t WHERE t.forum_id = {forums}.id AND ' . self::live('t') . '), '
            . 'post_count = (SELECT COUNT(*) FROM {posts} p JOIN {topics} t ON t.id = p.topic_id WHERE t.forum_id = {forums}.id AND '
            . self::live('t') . ' AND ' . self::live('p') . '), '
            . 'last_post_id = ' . $latest('last_post_id') . ', '
            . 'last_posted_at = ' . $latest('last_posted_at'));
    }

    /**
     * Adds a stats row for each member who has posted, then recounts every row. The other columns, such as the
     * trust level, are kept.
     */
    private function recountMembers(): void
    {
        $this->update('INSERT INTO {stats} (user_id) SELECT DISTINCT p.user_id FROM {posts} p '
            . 'WHERE p.user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {stats} s WHERE s.user_id = p.user_id)');

        $theirPosts = 'FROM {posts} p JOIN {topics} t ON t.id = p.topic_id WHERE p.user_id = {stats}.user_id AND '
            . self::live('t') . ' AND ' . self::live('p');

        $this->update('UPDATE {stats} SET '
            . 'topic_count = (SELECT COUNT(*) FROM {topics} t WHERE t.user_id = {stats}.user_id AND ' . self::live('t') . '), '
            . "post_count = (SELECT COUNT(*) {$theirPosts}), "
            . "last_posted_at = (SELECT MAX(p.created_at) {$theirPosts})");
    }

    private static function live(string $alias): string
    {
        return sprintf(self::LIVE, $alias);
    }

    /**
     * Runs a statement written with `{topics}`, `{posts}`, `{forums}` and `{stats}` for the prefixed table names.
     */
    private function update(string $sql): void
    {
        $this->db->query(strtr($sql, [
            '{topics}' => $this->topics,
            '{posts}'  => $this->posts,
            '{forums}' => $this->forums,
            '{stats}'  => $this->stats,
        ]));
    }
}
