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

use CodeIgniter\Exceptions\PageNotFoundException;
use Koru\Models\ForumModel;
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
        $pinned = $this->makeTopic($forum, ['title' => 'Pinned rules', 'is_pinned' => 1, 'last_posted_at' => '2026-11-01 10:00:00']);
        $newest = $this->makeTopic($forum, ['title' => 'Newest', 'slug' => 'newest', 'last_posted_at' => '2026-12-03 10:00:00']);
        $hidden = $this->makeTopic($forum, ['title' => 'Hidden', 'visibility' => 'pending', 'last_posted_at' => '2026-12-04 10:00:00']);

        $result = $this->get("forum/f/{$forum}-plugins");

        $result->assertOK();
        $result->assertSee('Plugins', 'h1');
        $result->assertDontSee('Hidden');
        $this->assertSame(['Pinned rules', 'Newest', 'Older'], $this->topicTitles($result->response()->getBody()));
        $result->assertSeeElement('a[href=' . site_url("forum/t/{$newest}-newest") . ']');

        // Paging on from a pinned topic reaches every unpinned one, though they are newer.
        $after = $this->get("forum/f/{$forum}-plugins", ['before' => $pinned]);
        $this->assertSame(['Newest', 'Older'], $this->topicTitles($after->response()->getBody()));

        // A hidden topic is no cursor, or paging from it would show that it exists.
        $this->expectException(PageNotFoundException::class);
        $this->get("forum/f/{$forum}-plugins", ['before' => $hidden]);
    }

    public function testNumberedPagesStopAtTheDepthLimitThenACursorPagesOn(): void
    {
        config('Koru')->topicsPerPage    = 2;
        config('Koru')->maxTopicListPage = 2;

        $forum = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);

        foreach (range(1, 6) as $n) {
            $this->makeTopic($forum, ['title' => "Topic {$n}", 'last_posted_at' => "2026-12-0{$n} 10:00:00"]);
        }

        $page2 = $this->get("forum/f/{$forum}-plugins", ['page' => 2]);
        $this->assertSame(['Topic 4', 'Topic 3'], $this->topicTitles($page2->response()->getBody()));

        preg_match('#<a class="koru-pager__older" href="([^"]+)"#', $page2->response()->getBody(), $older);
        $this->assertStringContainsString('before=', html_entity_decode($older[1] ?? ''));

        $query = [];
        parse_str((string) parse_url(html_entity_decode($older[1]), PHP_URL_QUERY), $query);
        $this->assertSame(['Topic 2', 'Topic 1'], $this->topicTitles($this->get("forum/f/{$forum}-plugins", $query)->response()->getBody()));

        $this->expectException(PageNotFoundException::class);
        $this->get("forum/f/{$forum}-plugins", ['page' => 3]);
    }

    public function testWrongSlugRedirectsToTheCanonicalForumAddressKeepingThePage(): void
    {
        $forum = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);

        $result = $this->get("forum/f/{$forum}-old-name", ['page' => 2]);

        $this->assertSame(301, $result->response()->getStatusCode());
        $this->assertSame(site_url("forum/f/{$forum}-plugins") . '?page=2', $result->getRedirectUrl());
    }

    public function testForumTopicsAndPostsUnderADeletedCategoryAreNotFound(): void
    {
        $category = $this->makeForum(['type' => 'category', 'title' => 'Staff', 'slug' => 'staff']);
        $forum    = $this->makeForum(['title' => 'Internal', 'slug' => 'internal', 'parent_id' => $category]);
        $topic    = $this->makeTopic($forum);
        $post     = $this->makePost($topic, $forum, ['position' => 2]);
        model(ForumModel::class)->delete($category);

        $served = [];

        // A permalink that redirected would leak the topic's slug before its page said not found.
        foreach (["forum/f/{$forum}-internal", "forum/t/{$topic}-a-topic", "forum/p/{$post}"] as $path) {
            try {
                $this->get($path);
                $served[] = $path;
            } catch (PageNotFoundException) {
                // Not found, as it should be.
            }
        }

        $this->assertSame([], $served);
    }

    public function testIssue45ForumPageNavigationListsTheCategories(): void
    {
        $community = $this->makeForum(['type' => 'category', 'title' => 'Community', 'slug' => 'community']);
        $archive   = $this->makeForum(['type' => 'category', 'title' => 'Archive', 'slug' => 'archive']);
        $forum     = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins', 'parent_id' => $community]);
        model(ForumModel::class)->delete($archive);

        $html = $this->get("forum/f/{$forum}-plugins")->response()->getBody();

        // The DOM assertions read any `#` in a selector as an ID, so the links come from the markup.
        preg_match('#<nav class="koru-rail koru-rail--nav".*?</nav>#s', $html, $nav);
        preg_match_all('#<a href="([^"]+)">([^<]+)</a>#', $nav[0] ?? '', $links);

        $hrefs = array_map(html_entity_decode(...), $links[1]);
        // The first link is Home.
        $categories = array_slice(array_combine($hrefs, $links[2]), 1);

        $this->assertSame([site_url('forum') . "#koru-category-{$community}" => 'Community'], $categories);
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
