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
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\TestResponse;
use Koru\Models\ForumModel;
use LogicException;
use Tests\Support\TestCase;
use Throwable;

/**
 * @internal
 */
final class AdminForumTest extends TestCase
{
    use AuthenticationTesting;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = fake(UserModel::class);
        $this->manager->addGroup('admin');
        $this->manager->addPermission('koru.forums.list', 'koru.forums.create', 'koru.forums.edit');
    }

    public function testOnlyForumManagersReachTheForumAdmin(): void
    {
        $admin = fake(UserModel::class);
        $admin->addGroup('admin');

        $this->actingAs($this->manager)->get(ADMIN_AREA)->assertSee(site_url(ADMIN_AREA . '/forums'));
        $this->actingAs($this->manager)->get(ADMIN_AREA . '/forums')->assertOK();
        $this->actingAs($this->manager)->get(ADMIN_AREA . '/forums/new')->assertSee(lang('Koru.parent'));

        $this->actingAs($admin)->get(ADMIN_AREA)->assertDontSee(site_url(ADMIN_AREA . '/forums'));
        $this->actingAs($admin)->get(ADMIN_AREA . '/forums')->assertRedirectTo(site_url(ADMIN_AREA));
    }

    public function testIssue42SavesAForumWithPositionLeftEmptyAtPositionZero(): void
    {
        $forum = $this->createForum(['type' => 'forum', 'title' => 'Show and tell', 'position' => '']);

        $this->assertSame(0, (int) $forum['position']);
    }

    public function testIssue42TheModelFillsInPositionAndSlug(): void
    {
        $forums = model(ForumModel::class);
        $news   = $forums->insert(['type' => 'forum', 'title' => 'News & Updates', 'position' => null]);
        $party  = $forums->insert(['type' => 'forum', 'title' => '🎉', 'slug' => '']);

        $this->seeInDatabase('koru_forums', ['id' => $news, 'slug' => 'news-updates', 'position' => 0]);
        $this->seeInDatabase('koru_forums', ['id' => $party, 'slug' => 'forum']);

        // An edit that only clears the slug, as the admin form sends it, makes it from the stored title.
        $forums->update($news, ['slug' => 'old']);
        $forums->update($news, ['slug' => '']);
        $this->seeInDatabase('koru_forums', ['id' => $news, 'slug' => 'news-updates']);
    }

    public function testNestingAForumUnderACategoryRecordsItsPlaceInTheTree(): void
    {
        $category = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $forum    = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $category['id']]);

        $this->assertSame("/{$category['id']}/", $category['path']);
        $this->assertSame(0, (int) $category['depth']);
        $this->assertSame("/{$category['id']}/{$forum['id']}/", $forum['path']);
        $this->assertSame(1, (int) $forum['depth']);

        // The list names each forum's parent, and still sorts and searches with the parent joined in.
        $this->actingAs($this->manager)->get(ADMIN_AREA . '/forums?sort=title&dir=desc&search=Plug')
            ->assertSee('Garret', 'td');
    }

    public function testMovingAForumMovesEverythingUnderIt(): void
    {
        $garret  = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $plugins = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $garret['id']]);
        $themes  = $this->createForum(['type' => 'forum', 'title' => 'Themes', 'parent_id' => (string) $plugins['id']]);
        $archive = $this->createForum(['type' => 'category', 'title' => 'Archive']);

        $this->saveForum($plugins, ['parent_id' => (string) $archive['id']])->assertRedirect();

        $themes = $this->db->table('koru_forums')->where('id', $themes['id'])->get()->getRowArray();
        $this->assertSame("/{$archive['id']}/{$plugins['id']}/{$themes['id']}/", $themes['path']);
        $this->assertSame(2, (int) $themes['depth']);
    }

    public function testRefusesToNestAForumUnderItselfOrAForumInsideIt(): void
    {
        $garret  = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $plugins = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $garret['id']]);

        foreach ([$garret, $plugins] as $parent) {
            $this->saveForum($garret, ['parent_id' => (string) $parent['id']])->assertSee(lang('Koru.parentIsDescendant'));
        }

        $this->seeInDatabase('koru_forums', ['id' => $garret['id'], 'parent_id' => null, 'path' => "/{$garret['id']}/"]);
    }

    public function testTheModelRefusesANestingLoopFromAnySave(): void
    {
        $forums  = model(ForumModel::class);
        $garret  = $forums->insert(['type' => 'category', 'title' => 'Garret', 'slug' => 'garret']);
        $plugins = $forums->insert(['type' => 'forum', 'title' => 'Plugins', 'slug' => 'plugins', 'parent_id' => $garret]);
        // Rows saved without their paths, as an import might leave them, mustn't hide the loop.
        $this->db->table('koru_forums')->update(['path' => '']);
        $refusal = null;

        try {
            $forums->update($garret, ['parent_id' => $plugins]);
        } catch (Throwable $e) {
            $refusal = $e;
        }

        $this->assertInstanceOf(LogicException::class, $refusal, 'A forum was saved under one of its own children.');
        $this->seeInDatabase('koru_forums', ['id' => $garret, 'parent_id' => null]);
    }

    public function testTheModelOnlyStoresWebAddressesForLinkForums(): void
    {
        $saved = model(ForumModel::class)->insert(['type' => 'link', 'title' => 'Docs', 'slug' => 'docs', 'link_url' => 'javascript:alert(1)']);

        $this->assertFalse($saved);
        $this->dontSeeInDatabase('koru_forums', ['title' => 'Docs']);
    }

    public function testRefusesToTurnAForumWithForumsUnderItIntoALink(): void
    {
        $garret = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $garret['id']]);

        $this->saveForum($garret, ['type' => 'link', 'link_url' => 'https://example.org'])->assertSee(lang('Koru.linkHasChildren'));
        $this->seeInDatabase('koru_forums', ['id' => $garret['id'], 'type' => 'category']);
    }

    /**
     * Posts the edit form of a forum with its own values, changed by $changes.
     *
     * @param array<string, mixed>  $forum
     * @param array<string, string> $changes
     */
    private function saveForum(array $forum, array $changes): TestResponse
    {
        $fields = ['type', 'title', 'slug', 'description', 'link_url', 'parent_id', 'position', 'is_open'];

        return $this->actingAs($this->manager)->post(
            ADMIN_AREA . "/forums/{$forum['id']}",
            ['fields' => $changes + array_map(strval(...), array_intersect_key($forum, array_flip($fields)))],
        );
    }

    /**
     * Posts the forum form for a new forum and returns its row.
     *
     * @param array<string, string> $fields
     *
     * @return array<string, mixed>
     */
    private function createForum(array $fields): array
    {
        $this->actingAs($this->manager)
            ->post(ADMIN_AREA . '/forums/new', ['fields' => $fields + ['slug' => '', 'description' => '', 'link_url' => '', 'parent_id' => '', 'position' => '0', 'is_open' => '1']])
            ->assertRedirect();

        return $this->db->table('koru_forums')->where('title', $fields['title'])->get()->getRowArray();
    }
}
