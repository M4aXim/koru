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

namespace Koru\Config;

use CodeIgniter\Config\BaseService;
use Koru\Policies\ForumAccess;
use Koru\Policies\Policy;

class Services extends BaseService
{
    public static function forumAccess(bool $getShared = true): ForumAccess
    {
        if ($getShared) {
            return static::getSharedInstance('forumAccess');
        }

        return new ForumAccess(db_connect(), service('cache'));
    }

    public static function koruPolicy(bool $getShared = true): Policy
    {
        if ($getShared) {
            return static::getSharedInstance('koruPolicy');
        }

        return new Policy(static::forumAccess());
    }
}
