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

/**
 * Shows members by their username, without badges.
 */
class Usernames implements AuthorProvider
{
    public function authors(array $userIds): array
    {
        $users = auth()->getProvider()
            ->withDeleted()
            ->select('id, username')
            ->whereIn('id', $userIds)
            ->asArray()
            ->findAll();

        $authors = [];

        foreach (array_column($users, 'username', 'id') as $id => $username) {
            $authors[$id] = new Author(self::nameFor((int) $id, $username));
        }

        return $authors;
    }

    /**
     * A site can be set up without usernames. Such a member gets a number, as their real name may be private.
     */
    public static function nameFor(int $userId, ?string $username): string
    {
        return $username ?? (string) lang('Koru.memberNumber', [(string) $userId]);
    }
}
