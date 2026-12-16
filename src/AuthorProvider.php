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
 * Tells what name and badges the site shows for its members. Name your class in `Config\Koru::$authors`. It's made without
 * constructor arguments.
 */
interface AuthorProvider
{
    /**
     * Asked once for all the authors on a page, so look them up together. Guests' pages are cached: when a name or badge
     * changes, call `service('pageVersions')->everythingChanged()`.
     *
     * @param list<int> $userIds each once, never empty
     *
     * @return array<int, Author> by user ID. Someone left out is shown by the name saved with what they wrote.
     */
    public function authors(array $userIds): array;
}
