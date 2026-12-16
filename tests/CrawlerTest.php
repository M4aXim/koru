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

use Bonfire\Users\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Config\Services;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class CrawlerTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    public function testSitemapListsOnlyWhatGuestsCanReadWhoeverAsksFirst(): void
    {
        $open  = $this->makeForum();
        $staff = $this->makeForum(['title' => 'Staff', 'slug' => 'staff']);
        $inner = $this->makeForum(['title' => 'Inner', 'slug' => 'inner', 'parent_id' => $staff]);
        service('forumAccess')->save($staff, ['admin' => ['view']]);

        $this->makeTopic($open, ['id' => 7, 'slug' => 'first', 'last_posted_at' => '2026-12-01 10:00:00']);
        $this->makeTopic($open, ['id' => 2000, 'slug' => 'second', 'last_posted_at' => '2026-12-03 10:00:00']);
        $this->makeTopic($open, ['id' => 4001, 'slug' => 'third', 'last_posted_at' => '2026-12-02 10:00:00']);
        $this->makeTopic($open, ['id' => 8, 'slug' => 'pending', 'visibility' => 'pending', 'last_posted_at' => '2026-12-04 10:00:00']);
        $this->makeTopic($staff, ['id' => 9, 'slug' => 'secret', 'last_posted_at' => '2026-12-05 10:00:00']);
        $this->makeTopic($inner, ['id' => 2500, 'slug' => 'inner-secret']);

        // What an admin's request leaves in the cache is what guests get next.
        $admin = fake(UserModel::class);
        $admin->addGroup('admin');
        $this->actingAs($admin)->get("forum/f/{$staff}-staff")->assertOK();

        $index = [
            site_url('forum/sitemap-1.xml') => '2026-12-03T10:00:00+00:00',
            site_url('forum/sitemap-3.xml') => '2026-12-02T10:00:00+00:00',
        ];
        $this->assertSame($index, $this->sitemap('forum/sitemap.xml'));
        $topics = [
            site_url('forum/t/7-first')     => '2026-12-01T10:00:00+00:00',
            site_url('forum/t/2000-second') => '2026-12-03T10:00:00+00:00',
        ];
        $this->assertSame($topics, $this->sitemap('forum/sitemap-1.xml'));

        // Cached, so a crawler can't make the database list every topic again.
        $this->makeTopic($open, ['id' => 10, 'slug' => 'new']);
        auth()->logout();
        $this->assertSame($index, $this->sitemap('forum/sitemap.xml'));
        $this->assertSame($topics, $this->sitemap('forum/sitemap-1.xml'));

        // A forum restricted since then leaves at once.
        service('forumAccess')->save($open, ['admin' => ['view']]);
        $this->assertSame([], $this->sitemap('forum/sitemap.xml'));
        $this->expectException(PageNotFoundException::class);
        $this->get('forum/sitemap-1.xml');
    }

    public function testRobotsTxtClosesTheCrawlerTrapsAndLinksTheSitemap(): void
    {
        config('Koru')->bots = ['GoodBot' => 'allow', 'SlowBot' => 'throttle', 'BadBot' => 'block', 'WorseBot' => 'block'];

        $response = $this->get('robots.txt')->response();

        $this->assertStringStartsWith('text/plain', $response->getHeaderLine('Content-Type'));
        $this->assertSame(
            <<<'TXT'
                User-agent: BadBot
                User-agent: WorseBot
                Disallow: /index.php/forum$
                Disallow: /index.php/forum?
                Disallow: /index.php/forum/

                User-agent: *
                Disallow: /index.php/forum/search
                Disallow: /index.php/forum/p/
                Disallow: /index.php/forum?*before=
                Disallow: /index.php/forum/*?*before=
                Disallow: /index.php/forum?*sort=
                Disallow: /index.php/forum/*?*sort=
                Disallow: /index.php/forum?*tab=
                Disallow: /index.php/forum/*?*tab=

                Sitemap: http://example.com/index.php/forum/sitemap.xml

                TXT,
            $response->getBody(),
        );
    }

    public function testEveryPageNamesItsCanonicalAddressAndFilterLinksAreNofollow(): void
    {
        config('Koru')->topicsPerPage = 1;
        config('Koru')->postsPerPage  = 1;

        $forum = $this->makeForum();
        $topic = $this->makeTopic($forum, posts: 2);
        $newer = $this->makeTopic($forum, ['last_posted_at' => '2026-12-02 10:00:00']);
        $this->makeTag('PHP', [$topic, $newer]);

        $canonicals = [
            'forum'                                    => 'forum',
            'forum?tab=unanswered'                     => 'forum',
            "forum?tab=unanswered&before={$newer}"     => 'forum',
            "forum/f/{$forum}-general"                 => "forum/f/{$forum}-general",
            "forum/f/{$forum}-general?page=2&ref=x"    => "forum/f/{$forum}-general?page=2",
            "forum/f/{$forum}-general?before={$newer}" => "forum/f/{$forum}-general",
            "forum/t/{$topic}-a-topic?ref=x"           => "forum/t/{$topic}-a-topic",
            "forum/t/{$topic}-a-topic/2"               => "forum/t/{$topic}-a-topic/2",
            "forum/tag/php?before={$newer}"            => 'forum/tag/php',
        ];

        $found = 0;

        foreach ($canonicals as $page => $canonical) {
            // Holds the links of the last page.
            Services::resetSingle('viewMeta');
            $html = (string) $this->get($page)->response()->getBody();

            preg_match_all('#<link rel="canonical" href="([^"]+)"#', $html, $links);
            $this->assertSame([site_url($canonical)], array_map(html_entity_decode(...), $links[1]), $page);

            preg_match_all('#<a [^>]+>#', $html, $anchors);
            $filters = preg_grep('#[?&](tab|before)=#', array_map(html_entity_decode(...), $anchors[0]));
            $this->assertSame([], preg_grep('# rel="nofollow"#', $filters, PREG_GREP_INVERT), $page);
            $found += count($filters);
        }

        $this->assertGreaterThan(0, $found);

        config('Koru')->home = 'index';
        Services::resetSingle('viewMeta');
        $this->get('forum')->assertSee('<link rel="canonical" href="' . site_url('forum') . '"');
    }

    /**
     * The addresses a sitemap lists, with when each last changed.
     *
     * @return array<string, string>
     */
    private function sitemap(string $path): array
    {
        $response = $this->get($path)->response();
        $this->assertStringStartsWith('application/xml', $response->getHeaderLine('Content-Type'));

        $entries = [];

        foreach (simplexml_load_string((string) $response->getBody())->children() as $entry) {
            $entries[(string) $entry->loc] = (string) $entry->lastmod;
        }

        return $entries;
    }
}
