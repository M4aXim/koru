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
}
