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
use CodeIgniter\Shield\Test\AuthenticationTesting;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class AdminForumTest extends TestCase
{
    use AuthenticationTesting;

    public function testOnlyForumManagersReachTheForumAdmin(): void
    {
        $manager = fake(UserModel::class);
        $manager->addGroup('admin');
        $manager->addPermission('koru.manage');

        $admin = fake(UserModel::class);
        $admin->addGroup('admin');

        $this->actingAs($manager)->get(ADMIN_AREA)->assertSee(site_url(ADMIN_AREA . '/forum'));
        $this->actingAs($manager)->get(ADMIN_AREA . '/forum')->assertSee(lang('Koru.adminEmptyTitle'));

        $this->actingAs($admin)->get(ADMIN_AREA)->assertDontSee(site_url(ADMIN_AREA . '/forum'));
        $this->actingAs($admin)->get(ADMIN_AREA . '/forum')->assertRedirectTo(site_url(ADMIN_AREA));
    }
}
