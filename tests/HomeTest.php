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

use Bonfire\View\Theme;
use Koru\Models\ForumModel;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class HomeTest extends TestCase
{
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
}
