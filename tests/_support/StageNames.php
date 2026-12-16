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

namespace Tests\Support;

use Koru\Author;
use Koru\AuthorProvider;

/**
 * A site that shows other names than usernames, and gives everyone two badges.
 */
final class StageNames implements AuthorProvider
{
    /**
     * @var list<list<int>> the IDs of each lookup
     */
    public static array $asked = [];

    public function authors(array $userIds): array
    {
        self::$asked[] = $userIds;
        $authors       = [];

        foreach (db_connect()->table('users')->whereIn('id', $userIds)->get()->getResult() as $user) {
            $authors[(int) $user->id] = new Author("The <i> {$user->username}", ['Staff <3', 'Founder']);
        }

        return $authors;
    }
}
