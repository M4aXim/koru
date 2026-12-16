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

use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Tests\Support\ForumFixtures;
use Tests\Support\FreshVisitors;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class GuestCacheTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;
    use FreshVisitors;

    private const string PUBLIC  = 'public, max-age=0, s-maxage=60, stale-while-revalidate=300';
    private const string PRIVATE = 'private, no-store';

    private int $forum;
    private int $topic;
    private string $topicPage;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-12-16 12:00:00');
        $this->forum     = $this->makeForum();
        $this->topic     = $this->makeTopic($this->forum);
        $this->topicPage = "forum/t/{$this->topic}-a-topic";
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testGuestsGetACachedPageUntilAWriteChangesIt(): void
    {
        $lists = ['forum', "forum/f/{$this->forum}-general", 'forum?tab=unanswered'];

        foreach ([$this->topicPage, ...$lists] as $page) {
            $first = $this->visit($page);

            $this->assertSame(200, $first->getStatusCode(), $page);
            $this->assertSame(self::PUBLIC, $first->getHeaderLine('Cache-Control'), $page);
            $this->assertSame([], $first->getCookies(), $page);

            // Behind Koru's back, so only a page built again shows it.
            $this->db->table('koru_topics')->update(['title' => "Not on {$page}"]);
            $second = $this->visit($page);

            $this->assertSame($this->html($first), $this->html($second), $page);
            $this->assertSame(self::PUBLIC, $second->getHeaderLine('Cache-Control'), $page);
            $this->assertSame($first->getHeaderLine('ETag'), $second->getHeaderLine('ETag'), $page);
        }

        $other     = $this->makeTopic($this->forum, ['title' => 'Other', 'slug' => 'other']);
        $otherPage = $this->html($this->visit("forum/t/{$other}-other"));
        $this->db->table('koru_posts')->where('topic_id', $other)->update(['body_html' => 'Unseen']);

        model('PostModel')->protect(false)->insert([
            'topic_id' => $this->topic, 'forum_id' => $this->forum, 'author_name' => 'Ben', 'position' => 2,
            'body_source' => 'Hi', 'body_html' => '<p>A fresh reply</p>', 'body_text' => 'Hi',
        ]);

        $this->assertStringContainsString('A fresh reply', $this->html($this->visit($this->topicPage)));

        foreach ($lists as $page) {
            $this->assertStringContainsString('Other', $this->html($this->visit($page)), $page);
        }

        // A busy topic doesn't cost the others their cached page.
        $this->assertSame($otherPage, $this->html($this->visit("forum/t/{$other}-other")));

        // Changes to what every page shows.
        model('ForumModel')->update($this->forum, ['title' => 'Renamed']);
        $this->assertStringContainsString('Renamed', $this->html($this->visit($this->topicPage)));

        $tag = $this->makeTag('News');
        model('TagModel')->tagTopic($this->topic, [$tag]);
        $this->assertStringContainsString('News', $this->html($this->visit($this->topicPage)));
        model('TagModel')->update($tag, ['name' => 'Updates']);
        $this->assertStringContainsString('Updates', $this->html($this->visit($this->topicPage)));
    }

    /**
     * A page's HTML without the time it took, which the theme prints.
     */
    private function html(ResponseInterface $response): string
    {
        return (string) preg_replace('/rendered in [\d.]+/', '', (string) $response->getBody());
    }
}
