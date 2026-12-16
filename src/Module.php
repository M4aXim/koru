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

namespace Koru;

use Bonfire\Config\Services;
use Bonfire\Core\BaseModule;
use Bonfire\Menus\MenuItem;
use Bonfire\Resources\ResourceTab;
use Koru\Resources\ForumResource;
use Koru\Resources\TagResource;
use Koru\Widgets\ThrottledWidget;

class Module extends BaseModule
{
    public function initAdmin(): void
    {
        service('resources')->register(ForumResource::class, icon: 'fas fa-comments');
        service('resources')->register(TagResource::class, icon: 'fas fa-tags');

        service('menus')->menu('sidebar')->collection('tools')->addItem(new MenuItem([
            'title'           => lang('Koru.pressure'),
            'namedRoute'      => 'koru-pressure',
            'fontAwesomeIcon' => 'fas fa-gauge-high',
            'permission'      => 'koru.manage',
        ]));

        Services::resourceTabs()->addTabFor('forums', new ResourceTab([
            'title'      => lang('Koru.access'),
            'url'        => 'forums/(id)/access',
            'permission' => 'koru.forums.edit',
        ]));

        service('dashboard')->register(new ThrottledWidget());
    }
}
