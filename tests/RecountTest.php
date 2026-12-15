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

namespace Tests;

use CodeIgniter\Test\StreamFilterTrait;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class RecountTest extends TestCase
{
    use ForumFixtures;
    use StreamFilterTrait;

    public function testRecountRebuildsCountersAndLastPointersFromPublishedPosts(): void
    {
        $forum = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);
        $this->db->table('koru_forums')->where('id', $forum)->update(['topic_count' => 99, 'post_count' => 99]);

        // Counters on the topics start wrong: the fixture's posts are added by hand.
        $a  = $this->makeTopic($forum, ['user_id' => 7, 'reply_count' => 50], posts: 0);
        $a1 = $this->makePost($a, $forum, ['position' => 1, 'user_id' => 7, 'created_at' => '2026-12-01 10:00:00']);
        $a2 = $this->makePost($a, $forum, ['position' => 2, 'user_id' => 8, 'created_at' => '2026-12-01 11:00:00']);
        $this->makePost($a, $forum, ['position' => 3, 'user_id' => 7, 'created_at' => '2026-12-01 12:00:00', 'visibility' => 'deleted']);

        $b  = $this->makeTopic($forum, ['user_id' => 8], posts: 0);
        $b1 = $this->makePost($b, $forum, ['position' => 1, 'user_id' => 8, 'created_at' => '2026-12-01 09:00:00']);

        $pending = $this->makeTopic($forum, ['user_id' => 7, 'visibility' => 'pending'], posts: 0);
        $this->makePost($pending, $forum, ['position' => 1, 'user_id' => 7, 'created_at' => '2026-12-01 14:00:00', 'visibility' => 'pending']);

        $this->db->table('koru_user_stats')->insert(['user_id' => 7, 'post_count' => 99, 'trust_level' => 2]);

        command('koru:recount');

        $this->seeInDatabase('koru_topics', ['id' => $a, 'reply_count' => 1, 'first_post_id' => $a1, 'last_post_id' => $a2, 'last_poster_id' => 8, 'last_posted_at' => '2026-12-01 11:00:00']);
        $this->seeInDatabase('koru_topics', ['id' => $b, 'reply_count' => 0, 'first_post_id' => $b1, 'last_post_id' => $b1, 'last_poster_id' => 8, 'last_posted_at' => '2026-12-01 09:00:00']);
        $this->seeInDatabase('koru_forums', ['id' => $forum, 'topic_count' => 2, 'post_count' => 3, 'last_post_id' => $a2, 'last_posted_at' => '2026-12-01 11:00:00']);
        $this->seeInDatabase('koru_user_stats', ['user_id' => 7, 'topic_count' => 1, 'post_count' => 1, 'trust_level' => 2, 'last_posted_at' => '2026-12-01 10:00:00']);
        $this->seeInDatabase('koru_user_stats', ['user_id' => 8, 'topic_count' => 1, 'post_count' => 2, 'last_posted_at' => '2026-12-01 11:00:00']);
        $this->assertStringContainsString('Counters rebuilt', $this->getStreamFilterBuffer());
    }
}
