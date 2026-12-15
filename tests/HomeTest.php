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
use Bonfire\View\Theme;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Koru\Models\ForumModel;
use Tests\Support\ForumFixtures;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class HomeTest extends TestCase
{
    use AuthenticationTesting;
    use ForumFixtures;

    protected function tearDown(): void
    {
        // Theme caches the theme list statically; clear the test theme for the next test
        self::setPrivateProperty(Theme::class, 'themeInfo', null);

        parent::tearDown();
    }

    public function testGuestSeesTheEmptyForumHomeInTheSiteTheme(): void
    {
        $result = $this->get('forum');

        $result->assertOK();
        $result->assertSee(lang('Koru.emptyTitle'));
        // Rendered inside Bonfire's App theme layout, not on its own
        $result->assertSeeElement('footer');
    }

    public function testFeedListsRecentTopicsFromEveryReadableForumThenPagesOnByCursor(): void
    {
        config('Koru')->topicsPerPage = 2;

        $plugins  = $this->makeForum(['title' => 'Plugins', 'slug' => 'plugins']);
        $help     = $this->makeForum(['title' => 'Help', 'slug' => 'help']);
        $staff    = $this->makeForum(['type' => 'category', 'title' => 'Staff', 'slug' => 'staff']);
        $internal = $this->makeForum(['title' => 'Internal', 'slug' => 'internal', 'parent_id' => $staff]);
        model(ForumModel::class)->delete($staff);

        $this->makeTopic($plugins, ['title' => 'Oldest', 'last_posted_at' => '2026-12-01 10:00:00']);
        $this->makeTopic($help, ['title' => 'Middle', 'last_posted_at' => '2026-12-02 10:00:00']);
        // Same last activity: the higher ID is newer.
        $this->makeTopic($plugins, ['title' => 'Tied first', 'last_posted_at' => '2026-12-03 10:00:00']);
        $this->makeTopic($help, ['title' => 'Tied second', 'last_posted_at' => '2026-12-03 10:00:00']);
        $this->makeTopic($help, ['title' => 'Pending', 'visibility' => 'pending', 'last_posted_at' => '2026-12-04 10:00:00']);
        $this->makeTopic($internal, ['title' => 'Staff only', 'last_posted_at' => '2026-12-05 10:00:00']);

        $result = $this->get('forum');
        $html   = $result->response()->getBody();

        $result->assertOK();
        $this->assertSame(['Tied second', 'Tied first'], $this->topicTitles($html));
        $result->assertSeeLink('Help');

        $older = $this->olderLink($html);
        $this->assertSame(['Middle', 'Oldest'], $this->topicTitles($this->get('forum', $older)->response()->getBody()));
    }

    public function testUnansweredTabListsTopicsWithNoRepliesAndNoAnswerAtARealAddress(): void
    {
        config('Koru')->topicsPerPage = 1;

        $forum = $this->makeForum();
        $this->makeTopic($forum, ['title' => 'Quiet', 'last_posted_at' => '2026-12-01 10:00:00']);
        $this->makeTopic($forum, ['title' => 'Also quiet', 'last_posted_at' => '2026-12-02 10:00:00']);
        $this->makeTopic($forum, ['title' => 'Busy', 'last_posted_at' => '2026-12-03 10:00:00'], posts: 2);
        $this->makeTopic($forum, ['title' => 'Answered', 'answer_post_id' => 99, 'last_posted_at' => '2026-12-04 10:00:00']);

        $result = $this->get('forum', ['tab' => 'unanswered']);
        $html   = $result->response()->getBody();

        $this->assertSame(['Also quiet'], $this->topicTitles($html));
        // The tab is a link that works without JavaScript, and htmx swaps in the same page's feed.
        $tab = site_url('forum') . '?tab=unanswered';
        $this->assertSame(['Unanswered', $tab, $tab, 'true'], $this->currentTab($html));

        $this->assertSame(['Quiet'], $this->topicTitles($this->get('forum', $this->olderLink($html))->response()->getBody()));
    }

    public function testMyTopicsTabIsOnlyForSignedInMembersAndGuestsGetASignInCard(): void
    {
        $member = fake(UserModel::class);
        $forum  = $this->makeForum();
        $this->makeTopic($forum, ['title' => 'Mine', 'user_id' => $member->id]);
        $this->makeTopic($forum, ['title' => 'Theirs', 'user_id' => fake(UserModel::class)->id]);

        $guest = $this->get('forum');
        $guest->assertSeeLink(lang('Koru.signIn'));
        $guest->assertDontSee(lang('Koru.tabMine'), 'a');

        $mine = $this->actingAs($member)->get('forum', ['tab' => 'mine']);
        $this->assertSame(['Mine'], $this->topicTitles($mine->response()->getBody()));
        $mine->assertDontSee(lang('Koru.signIn'), 'a');

        auth()->logout();
        $this->expectException(PageNotFoundException::class);
        $this->get('forum', ['tab' => 'mine']);
    }

    public function testFeedRailCategoryLinkOpensItsSectionInTheCategoryIndex(): void
    {
        config('Koru')->home = 'feed';

        $category = $this->makeForum(['type' => 'category', 'title' => 'Topics', 'slug' => 'topics']);
        $this->makeForum(['title' => 'General discussion', 'slug' => 'general', 'parent_id' => $category]);

        $feed = $this->get('forum');
        $feed->assertOK();
        $feed->assertDontSee('General discussion');
        $this->assertStringContainsString('href="' . site_url("forum/categories#koru-category-{$category}") . '"', html_entity_decode($feed->response()->getBody()));

        $index = $this->get('forum/categories');
        $index->assertOK();
        $index->assertSeeElement("section[id=koru-category-{$category}]");
        $index->assertSee('General discussion', 'h3');

        config('Koru')->home = 'index';
        $this->assertStringContainsString('href="' . site_url("forum#koru-category-{$category}") . '"', html_entity_decode($this->get('forum')->response()->getBody()));
    }

    public function testIndexHomeListsCategoriesWithTheirForums(): void
    {
        config('Koru')->home = 'index';

        $forums = model(ForumModel::class);
        $garret = $forums->insert(['type' => 'category', 'title' => 'Garret', 'slug' => 'garret', 'position' => 2]);
        $forums->insert(['type' => 'category', 'title' => 'Meta', 'slug' => 'meta', 'position' => 1]);
        $plugins = $forums->insert(['type' => 'forum', 'title' => 'Plugins', 'slug' => 'plugins', 'parent_id' => $garret]);
        $forums->insert(['type' => 'link', 'title' => 'Docs', 'slug' => 'docs', 'parent_id' => $garret, 'link_url' => 'https://example.org/docs']);
        $regional = $forums->insert(['type' => 'category', 'title' => 'Regional', 'slug' => 'regional', 'parent_id' => $garret]);
        $this->db->table('koru_forums')->where('id', $plugins)->update(['topic_count' => 1200, 'post_count' => 3400]);

        $result = $this->get('forum');
        $body   = (string) $result->response()->getBody();

        $result->assertOK();
        $result->assertSee('assets/koru/css/koru');
        $result->assertSee('Meta', 'h2');
        $result->assertSee('Garret', 'h2');
        $this->assertLessThan(strpos($body, 'Garret'), strpos($body, 'Meta'), 'Categories are in position order');
        $result->assertSee('Plugins', 'h3');
        $result->assertSeeElement('a[href=' . site_url("forum/f/{$plugins}-plugins") . ']');
        // A category has no forum page to link to.
        $result->assertSee('Regional', 'h3');
        $result->assertDontSeeElement('a[href=' . site_url("forum/f/{$regional}-regional") . ']');
        $result->assertSee(lang('Koru.topicCount', [1200]));
        $result->assertSee(lang('Koru.postCount', [3400]));
        $result->assertSee(lang('Koru.noPostsYet'));
        $result->assertSeeLink('Docs');
        $result->assertSeeElement('a[href=https://example.org/docs]');
    }

    public function testIndexHomeLinksAForumWhoseSlugWasSavedWithUnsafeCharacters(): void
    {
        config('Koru')->home = 'index';

        $forum = model(ForumModel::class)->insert(['type' => 'forum', 'title' => 'News', 'slug' => 'News/Updates?']);

        $result = $this->get('forum');

        $result->assertOK();
        $result->assertSeeElement('a[href=' . site_url("forum/f/{$forum}-newsupdates") . ']');
    }

    public function testIndexHomeHidesTheForumsOfADeletedCategory(): void
    {
        config('Koru')->home = 'index';

        $forums  = model(ForumModel::class);
        $archive = $forums->insert(['type' => 'category', 'title' => 'Archive', 'slug' => 'archive']);
        $forums->insert(['type' => 'forum', 'title' => 'Old stuff', 'slug' => 'old-stuff', 'parent_id' => $archive]);
        $forums->delete($archive);

        $this->get('forum')->assertDontSee('Old stuff');
    }

    public function testThemeCanOverrideAKoruView(): void
    {
        self::setPrivateProperty(Theme::class, 'themeInfo', [
            ['name' => 'KoruTest', 'path' => SUPPORTPATH . 'Themes/KoruTest/', 'hasComponents' => false],
        ]);
        config('Koru')->theme = 'KoruTest';

        $result = $this->get('forum');

        $result->assertOK();
        $result->assertSee("The theme's own forum home.");
        $result->assertDontSee(lang('Koru.emptyTitle'));
    }

    /**
     * The current tab's label, `href`, `hx-get` and `hx-push-url`.
     *
     * @return list<string>
     */
    private function currentTab(string $html): array
    {
        $document = new DOMDocument();
        @$document->loadHTML($html);
        $tab = (new DOMXPath($document))->query('//nav[@class="koru-tabs"]/a[@aria-current="page"]')->item(0);

        if (! $tab instanceof DOMElement) {
            return [];
        }

        return [$tab->textContent, $tab->getAttribute('href'), $tab->getAttribute('hx-get'), $tab->getAttribute('hx-push-url')];
    }
}
