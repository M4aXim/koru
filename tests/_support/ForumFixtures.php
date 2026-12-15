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

namespace Tests\Support;

use Koru\Models\ForumModel;

/**
 * Writes forums, topics and posts straight to the tables, with counters already right,
 * for tests of the read path.
 */
trait ForumFixtures
{
    protected function makeForum(array $data = []): int
    {
        return (int) model(ForumModel::class)->insert($data + ['type' => 'forum', 'title' => 'General', 'slug' => 'general']);
    }

    /**
     * A topic with `$posts` posts, numbered from 1. The topic's last activity is its last post's time.
     */
    protected function makeTopic(int $forumId, array $data = [], int $posts = 1): int
    {
        $postedAt = $data['last_posted_at'] ?? '2026-12-01 12:00:00';

        $this->db->table('koru_topics')->insert($data + [
            'forum_id'       => $forumId,
            'author_name'    => 'Ada',
            'title'          => 'A topic',
            'slug'           => 'a-topic',
            'last_posted_at' => $postedAt,
            'reply_count'    => max(0, $posts - 1),
            'created_at'     => $postedAt,
        ]);
        $topicId = (int) $this->db->insertID();

        $ids = [];

        for ($position = 1; $position <= $posts; $position++) {
            $ids[] = $this->makePost($topicId, $forumId, ['position' => $position]);
        }

        if ($ids !== []) {
            $this->db->table('koru_topics')->where('id', $topicId)->update(['first_post_id' => $ids[0], 'last_post_id' => end($ids)]);
        }

        return $topicId;
    }

    protected function makePost(int $topicId, int $forumId, array $data): int
    {
        $body = $data['body_source'] ?? 'Post number ' . $data['position'];

        $this->db->table('koru_posts')->insert($data + [
            'topic_id'    => $topicId,
            'forum_id'    => $forumId,
            'author_name' => 'Ada',
            'body_source' => $body,
            'body_html'   => '<p>' . esc($body) . '</p>',
            'body_text'   => $body,
            'created_at'  => '2026-12-01 12:00:00',
        ]);

        return (int) $this->db->insertID();
    }
}
