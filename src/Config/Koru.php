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

use CodeIgniter\Config\BaseConfig;

class Koru extends BaseConfig
{
    /**
     * The URI segment the public forum lives under, e.g. `forum` serves it at `/forum`.
     */
    public string $routePrefix = 'forum';

    /**
     * What the forum home shows: `feed` (recent discussions across all forums)
     * or `index` (categories with their forums).
     */
    public string $home = 'feed';

    /**
     * The site theme the public forum renders in.
     */
    public string $theme = 'App';

    /**
     * The theme layout Koru's views extend, and the section they fill.
     */
    public string $layout = 'master';

    public string $section = 'main';

    /**
     * How many topics a page of the feed, a forum or a tag lists.
     */
    public int $topicsPerPage = 25;

    /**
     * How many posts a topic page shows. Changing it moves posts to other pages, so old page links land elsewhere.
     */
    public int $postsPerPage = 20;

    /**
     * How deep `?page=N` goes in a topic list. Past it, an "Older topics" link pages on with a `?before=` cursor,
     * so a crawler can't make the database count past thousands of rows.
     */
    public int $maxTopicListPage = 10;

    /**
     * How many requests a minute each tier gets for each class of route, at least 1. `read` is forum and topic pages,
     * `expensive` is search and `?before=` pages, and `write` is anything that changes something. Guests share a budget
     * per IPv4 address or IPv6 /64 network, and members have one each.
     *
     * @var array{
     *     guest: array{read: int, expensive: int, write: int},
     *     member: array{read: int, expensive: int, write: int},
     *     trusted: array{read: int, expensive: int, write: int},
     *     staff: array{read: int, expensive: int, write: int}
     * }
     */
    public array $throttle = [
        'guest'   => ['read' => 120, 'expensive' => 20, 'write' => 10],
        'member'  => ['read' => 240, 'expensive' => 40, 'write' => 20],
        'trusted' => ['read' => 360, 'expensive' => 60, 'write' => 40],
        'staff'   => ['read' => 600, 'expensive' => 120, 'write' => 120],
    ];

    /**
     * The trust level a member needs for the `trusted` budgets. Staff are those with the `koru.moderate` permission.
     */
    public int $trustedLevel = 2;
}
