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

use Bonfire\Core\BaseModule;
use Koru\Resources\ForumResource;

class Module extends BaseModule
{
    public function initAdmin(): void
    {
        service('resources')->register(ForumResource::class, icon: 'fas fa-comments');
    }
}
