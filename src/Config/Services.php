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
use Koru\HostLookup;
use Koru\PageVersions;
use Koru\Policies\BotPolicy;
use Koru\Policies\ForumAccess;
use Koru\Policies\Policy;
use Koru\Posting;
use Koru\PressureMode;
use Koru\ThrottleLog;

class Services extends BaseService
{
    public static function botPolicy(bool $getShared = true): BotPolicy
    {
        if ($getShared) {
            return static::getSharedInstance('botPolicy');
        }

        return new BotPolicy(service('cache'), new HostLookup());
    }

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

    public static function koruPosting(bool $getShared = true): Posting
    {
        if ($getShared) {
            return static::getSharedInstance('koruPosting');
        }

        return new Posting(db_connect());
    }

    public static function pageVersions(bool $getShared = true): PageVersions
    {
        if ($getShared) {
            return static::getSharedInstance('pageVersions');
        }

        return new PageVersions(db_connect(), service('cache'));
    }

    public static function pressureMode(bool $getShared = true): PressureMode
    {
        if ($getShared) {
            return static::getSharedInstance('pressureMode');
        }

        return new PressureMode(service('cache'));
    }

    public static function throttleLog(bool $getShared = true): ThrottleLog
    {
        if ($getShared) {
            return static::getSharedInstance('throttleLog');
        }

        return new ThrottleLog(db_connect(), service('cache'));
    }
}
