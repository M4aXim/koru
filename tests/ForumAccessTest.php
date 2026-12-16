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
use Bonfire\Users\User;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\Mock\MockCache;
use Config\Services;
use Koru\Models\ForumModel;
use Koru\Policies\ForumAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class ForumAccessTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    public function testRestrictedContentShowsOnlyToItsGroups(): void
    {
        $member = fake(UserModel::class);
        $tester = $this->userIn('beta');

        $public  = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);
        $secret  = $this->makeForum(['type' => 'category', 'title' => 'Beta', 'slug' => 'beta']);
        $testing = $this->makeForum(['title' => 'Testing', 'slug' => 'testing', 'parent_id' => $secret]);
        $this->makeTopic($public, ['title' => 'Open topic', 'user_id' => $member->id, 'last_posted_at' => '2026-12-01 10:00:00']);
        $topic = $this->makeTopic($testing, ['title' => 'Secret topic', 'user_id' => $member->id, 'last_posted_at' => '2026-12-02 10:00:00']);
        $post  = $this->makePost($topic, $testing, ['position' => 2]);
        $this->db->table('koru_forums')->where('id', $testing)->update(['topic_count' => 1234]);

        service('forumAccess')->save($secret, ['beta' => ['view', 'start', 'reply']]);

        $pages = ["forum/f/{$testing}-testing", "forum/t/{$topic}-a-topic", "forum/p/{$post}", "forum?before={$topic}"];

        $this->assertSame([404, 404, 404, 404], array_map($this->statusOf(...), $pages));
        $this->assertSame(['Open topic'], $this->topicTitles($this->body('forum')));
        $this->assertSame(['Open topic'], $this->topicTitles($this->body('forum?tab=unanswered')));

        // Its author lost access with everyone else outside the group.
        $this->actingAs($member);
        $this->assertSame([404, 404, 404, 404], array_map($this->statusOf(...), $pages));
        $this->assertSame(['Open topic'], $this->topicTitles($this->body('forum?tab=mine')));

        config('Koru')->home = 'index';
        $index               = $this->body('forum');
        $this->assertStringContainsString('Plugins', $index);

        // Neither the index nor the rail of any other page names the forum, its category or its counts.
        foreach ([$index, $this->body("forum/f/{$public}-plugins")] as $html) {
            foreach (['Beta', 'Testing', lang('Koru.topicCount', [1234])] as $leak) {
                $this->assertStringNotContainsString($leak, $html);
            }
        }

        $this->actingAs($tester);
        $this->assertSame([200, 200, 302, 200], array_map($this->statusOf(...), $pages));
        $this->assertStringContainsString(lang('Koru.topicCount', [1234]), $this->body('forum'));
    }

    /**
     * @param array<string, array<string, list<string>>> $restrictions by forum of the fixture, then by group
     * @param array<string, list<string>>                $buttons      the buttons each reader sees
     * @param array<string, int|string>                  $forum
     * @param array<string, int|string>                  $topic
     */
    #[DataProvider('providePagesOfferOnlyWhatTheReaderMayDo')]
    public function testPagesOfferOnlyWhatTheReaderMayDo(array $restrictions, array $buttons, array $forum = [], array $topic = []): void
    {
        $users        = ['guest' => null, 'member' => fake(UserModel::class), 'beta' => $this->userIn('beta')];
        $ids          = ['category' => $this->makeForum(['type' => 'category', 'title' => 'News', 'slug' => 'news'])];
        $ids['forum'] = $this->makeForum($forum + ['parent_id' => $ids['category']]);
        $topicId      = $this->makeTopic($ids['forum'], $topic);

        foreach ($restrictions as $name => $groups) {
            service('forumAccess')->save($ids[$name], $groups);
        }

        $shown = [];

        foreach ($users as $name => $user) {
            if ($user !== null) {
                $this->actingAs($user);
            }

            $html = $this->body("forum/f/{$ids['forum']}-general") . $this->body("forum/t/{$topicId}-a-topic");
            preg_match_all('#<button\b[^>]*>([^<]+)</button>#', $html, $matches);
            $shown[$name] = array_values(array_intersect($matches[1], ['New topic', 'Reply']));
        }

        $this->assertSame($buttons, $shown);
    }

    /**
     * @return iterable<string, list<array<string, array<string, list<string>>|int|list<string>|string>>>
     */
    public static function providePagesOfferOnlyWhatTheReaderMayDo(): iterable
    {
        $all  = ['view', 'start', 'reply'];
        $both = ['New topic', 'Reply'];

        yield 'no restriction' => [[], ['guest' => [], 'member' => $both, 'beta' => $both]];

        yield 'everyone reads and replies, a group starts topics' => [
            ['forum' => ['*' => ['view', 'reply'], 'beta' => $all]],
            ['guest' => [], 'member' => ['Reply'], 'beta' => $both],
        ];

        yield 'inherited from the category' => [
            ['category' => ['*' => ['view'], 'beta' => $all]],
            ['guest' => [], 'member' => [], 'beta' => $both],
        ];

        yield 'the forum overrides its category' => [
            ['category' => ['*' => ['view'], 'beta' => $all], 'forum' => ['*' => $all]],
            ['guest' => [], 'member' => $both, 'beta' => $both],
        ];

        yield 'closed for new topics' => [[], ['guest' => [], 'member' => ['Reply'], 'beta' => ['Reply']], ['is_open' => 0]];

        yield 'locked topic' => [[], ['guest' => [], 'member' => ['New topic'], 'beta' => ['New topic']], [], ['status' => 'locked']];
    }

    public function testAccessIsCachedUntilItChangesOrAForumMoves(): void
    {
        $secret = $this->makeForum(['type' => 'category', 'title' => 'Beta', 'slug' => 'beta']);
        $forum  = $this->makeForum();
        $page   = "forum/f/{$forum}-general";

        $this->assertSame(200, $this->statusOf($page));

        // Only a change made through Koru clears the cache, so one made behind its back shows the cache is used.
        $this->db->table('koru_forum_access')->insert(['forum_id' => $forum, 'group' => 'beta']);
        $this->startNewRequest();
        $this->assertSame(200, $this->statusOf($page));

        // Another web server, whose cache is its own.
        $cache = new MockCache();
        $this->assertTrue((new ForumAccess($this->db, $cache))->allows(null, 'view', $secret));

        service('forumAccess')->save($secret, ['beta' => ['view']]);
        $this->startNewRequest();
        $this->assertSame(404, $this->statusOf($page));
        $this->assertFalse((new ForumAccess($this->db, $cache))->allows(null, 'view', $secret));

        service('forumAccess')->save($forum, null);
        $this->startNewRequest();
        $this->assertSame(200, $this->statusOf($page));

        model(ForumModel::class)->update($forum, ['parent_id' => $secret]);
        $this->startNewRequest();
        $this->assertSame(404, $this->statusOf($page));

        // A forum the cache has never heard of, as an import adds, isn't taken for an unrestricted one.
        $this->db->table('koru_forums')->insert(['title' => 'Imported', 'slug' => 'imported', 'parent_id' => $secret]);
        $imported = $this->db->insertID();
        $this->db->table('koru_forums')->where('id', $imported)->update(['path' => "/{$secret}/{$imported}/"]);
        $this->startNewRequest();
        $this->assertSame(404, $this->statusOf("forum/f/{$imported}-imported"));
    }

    /**
     * Drops what the services hold in memory, as the end of a request does, and keeps the cache.
     */
    private function startNewRequest(): void
    {
        Services::resetSingle('koruPolicy');
        Services::resetSingle('forumAccess');
    }

    private function userIn(string $group): User
    {
        $user = fake(UserModel::class);
        $user->addGroup($group);

        return $user;
    }

    private function statusOf(string $url): int
    {
        try {
            return $this->get(...$this->split($url))->response()->getStatusCode();
        } catch (PageNotFoundException) {
            return 404;
        }
    }

    private function body(string $url): string
    {
        return (string) $this->get(...$this->split($url))->response()->getBody();
    }

    /**
     * The path and query parameters that get() takes apart.
     *
     * @return array{string, array<string, string>}
     */
    private function split(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return [(string) parse_url($url, PHP_URL_PATH), $query];
    }
}
