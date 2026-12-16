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

use CodeIgniter\Shield\Entities\User;
use Koru\Entities\Post;
use Koru\Entities\Topic;

/**
 * Asks the site's AuthorProvider how to show authors.
 */
final class Authors
{
    /**
     * Gives the posts or topics their `author`, in one lookup. Those of a guest or an erased member, and those the site
     * doesn't name, get the name saved on them.
     *
     * @template T of Post|Topic
     *
     * @param list<T> $written
     *
     * @return list<T>
     */
    public static function loadFor(array $written): array
    {
        $ids     = array_values(array_unique(array_filter(array_map(static fn (Post|Topic $item): ?int => $item->user_id, $written))));
        $authors = $ids === [] ? [] : self::provider()->authors($ids);

        foreach ($written as $item) {
            $item->author = $authors[$item->user_id ?? 0] ?? new Author($item->author_name);
        }

        return $written;
    }

    /**
     * The name to save with what a member writes, for when they are gone.
     */
    public static function nameOf(User $user): string
    {
        $author = self::provider()->authors([(int) $user->id])[(int) $user->id] ?? null;

        return mb_substr($author->name ?? Usernames::nameFor((int) $user->id, $user->username), 0, 255);
    }

    private static function provider(): AuthorProvider
    {
        $class = config('Koru')->authors;

        return new $class();
    }
}
