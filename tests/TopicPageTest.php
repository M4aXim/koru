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

use CodeIgniter\Database\Query;
use CodeIgniter\Events\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class TopicPageTest extends TestCase
{
    use ForumFixtures;

    public function testPageNShowsOnlyThePostsInItsPositionRange(): void
    {
        config('Koru')->postsPerPage = 3;

        $topic = $this->makeTopic($this->makeForum(), ['title' => 'Hello there'], posts: 7);

        $result = $this->get("forum/t/{$topic}-a-topic/2");

        $result->assertOK();
        $result->assertSee('Hello there', 'h1');
        $result->assertSee('Post number 4');
        $result->assertSee('Post number 6');
        $result->assertDontSee('Post number 3');
        $result->assertDontSee('Post number 7');
    }

    public function testTopicPageStaysWithinItsQueryBudget(): void
    {
        $topic = $this->makeTopic($this->makeForum(), posts: 45);

        $this->assertQueryBudget("forum/t/{$topic}-a-topic/2");

        // Members' names take a lookup. By now the forums' access is cached, as it is for all but one page in five minutes.
        $this->db->table('koru_posts')->update(['user_id' => 1]);
        $this->assertQueryBudget("forum/t/{$topic}-a-topic/3");
    }

    private function assertQueryBudget(string $page): void
    {
        $queries = [];
        $count   = static function (Query $query) use (&$queries): void {
            $queries[] = $query->getQuery();
        };
        Events::on('DBQuery', $count);

        try {
            $this->get($page)->assertOK();
        } finally {
            Events::removeListener('DBQuery', $count);
        }

        $this->assertLessThanOrEqual(8, count($queries), implode("\n", $queries));
    }

    public function testPostPermalinkRedirectsToThePageHoldingThePost(): void
    {
        config('Koru')->postsPerPage = 3;

        $forum = $this->makeForum();
        $topic = $this->makeTopic($forum, posts: 4);
        $fifth = $this->makePost($topic, $forum, ['position' => 5]);

        $result = $this->get("forum/p/{$fifth}");

        $result->assertRedirectTo(site_url("forum/t/{$topic}-a-topic/2") . "#p{$fifth}");
    }

    #[DataProvider('provideNonCanonicalAddressRedirectsPermanently')]
    public function testNonCanonicalAddressRedirectsPermanently(string $path, string $canonical): void
    {
        config('Koru')->postsPerPage = 3;

        $topic = $this->makeTopic($this->makeForum(), posts: 4);

        $result = $this->get('forum/t/' . str_replace('{id}', (string) $topic, $path));

        $this->assertSame(301, $result->response()->getStatusCode());
        $this->assertSame(site_url('forum/t/' . str_replace('{id}', (string) $topic, $canonical)), $result->getRedirectUrl());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideNonCanonicalAddressRedirectsPermanently(): iterable
    {
        yield 'wrong slug' => ['{id}-old-title/2', '{id}-a-topic/2'];

        yield 'no slug' => ['{id}', '{id}-a-topic'];

        yield 'page 1 spelled out' => ['{id}-a-topic/1', '{id}-a-topic'];
    }
}
