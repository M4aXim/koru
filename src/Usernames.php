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

use CodeIgniter\Shield\Config\Auth;

/**
 * Shows members by their username, without badges.
 */
class Usernames implements AuthorProvider
{
    public function authors(array $userIds): array
    {
        $config = config(Auth::class);
        $users  = db_connect($config->DBGroup)->table($config->tables['users'])
            ->select('id, username')
            ->whereIn('id', $userIds)
            ->where('username IS NOT NULL')
            ->get()->getResultArray();

        return array_map(static fn (string $name): Author => new Author($name), array_column($users, 'username', 'id'));
    }
}
