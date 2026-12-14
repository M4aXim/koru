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
use Tests\Support\TestCase;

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

    public function testNestingAForumUnderACategoryRecordsItsPlaceInTheTree(): void
    {
        $category = $this->createForum(['type' => 'category', 'title' => 'Garret']);
        $forum    = $this->createForum(['type' => 'forum', 'title' => 'Plugins', 'parent_id' => (string) $category['id']]);

        $this->assertSame("/{$category['id']}/", $category['path']);
        $this->assertSame(0, (int) $category['depth']);
        $this->assertSame("/{$category['id']}/{$forum['id']}/", $forum['path']);
        $this->assertSame(1, (int) $forum['depth']);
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
