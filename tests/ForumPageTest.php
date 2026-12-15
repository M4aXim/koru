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

use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class ForumPageTest extends TestCase
{
    use ForumFixtures;

    public function testForumListsPinnedTopicsFirstThenNewestActivity(): void
    {
        $forum = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);
        $this->makeTopic($forum, ['title' => 'Older', 'last_posted_at' => '2026-12-01 10:00:00']);
        $this->makeTopic($forum, ['title' => 'Pinned rules', 'is_pinned' => 1, 'last_posted_at' => '2026-11-01 10:00:00']);
        $this->makeTopic($forum, ['title' => 'Newest', 'last_posted_at' => '2026-12-03 10:00:00']);
        $this->makeTopic($forum, ['title' => 'Hidden', 'visibility' => 'pending', 'last_posted_at' => '2026-12-04 10:00:00']);

        $result = $this->get("forum/f/{$forum}-plugins");

        $result->assertOK();
        $result->assertSee('Plugins', 'h1');
        $result->assertDontSee('Hidden');
        $this->assertSame(['Pinned rules', 'Newest', 'Older'], $this->topicTitles($result->response()->getBody()));
    }

    /**
     * @return list<string>
     */
    private function topicTitles(string $html): array
    {
        preg_match_all('#<a class="koru-topic__title"[^>]*>([^<]+)</a>#', $html, $matches);

        return $matches[1];
    }
}
