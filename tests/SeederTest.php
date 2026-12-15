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

use Config\Database;
use Koru\Database\Seeds\KoruSeeder;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class SeederTest extends TestCase
{
    public function testSeederFillsTopicsWithNumberedPostsAndMatchingCounters(): void
    {
        $seeder = new KoruSeeder(config(Database::class));
        $seeder->setSilent(true);
        $seeder->posts = 120;
        $seeder->run();

        $this->assertSame(120, $this->db->table('koru_posts')->countAllResults());

        // Every topic's posts are numbered 1 to n with no gaps, and its reply count is n - 1.
        $topics = $this->db->table('koru_topics t')
            ->select('t.id, t.reply_count, COUNT(p.id) AS posts, MIN(p.position) AS first_position, MAX(p.position) AS last_position')
            ->join('koru_posts p', 'p.topic_id = t.id')
            ->groupBy(['t.id', 't.reply_count'])
            ->get()->getResultArray();
        $this->assertNotSame([], $topics);

        foreach ($topics as $topic) {
            $this->assertSame(
                [1, (int) $topic['posts'], (int) $topic['posts'] - 1],
                [(int) $topic['first_position'], (int) $topic['last_position'], (int) $topic['reply_count']],
            );
        }

        $forumPosts = (int) $this->db->table('koru_forums')->selectSum('post_count')->get()->getRow('post_count');
        $this->assertSame(120, $forumPosts);
    }
}
