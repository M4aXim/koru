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

    /**
     * A tag on the topics.
     *
     * @param list<int> $topicIds
     */
    protected function makeTag(string $name, array $topicIds = []): int
    {
        $this->db->table('koru_tags')->insert(['name' => $name, 'slug' => strtolower($name), 'color' => '#2fa568']);
        $tagId = (int) $this->db->insertID();

        foreach ($topicIds as $topicId) {
            $this->db->table('koru_topic_tags')->insert(['topic_id' => $topicId, 'tag_id' => $tagId]);
        }

        return $tagId;
    }

    /**
     * The titles of a topic list's rows, in order.
     *
     * @return list<string>
     */
    protected function topicTitles(string $html): array
    {
        preg_match_all('#<a class="koru-topic__title"[^>]*>([^<]+)</a>#', $html, $matches);

        return $matches[1];
    }

    /**
     * The query of a topic list's "Older topics" link.
     *
     * @return array<string, string>
     */
    protected function olderLink(string $html): array
    {
        preg_match('#<a class="koru-pager__older" href="([^"]+)"#', $html, $older);

        $query = [];
        parse_str((string) parse_url(html_entity_decode($older[1] ?? ''), PHP_URL_QUERY), $query);

        return $query;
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
