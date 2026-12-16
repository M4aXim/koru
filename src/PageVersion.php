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
 * What a page's content depends on, at one moment. See PageVersions.
 */
final readonly class PageVersion
{
    /**
     * @param string $current   changes with anything the page shows
     * @param string $withdrawn changes only when something on the page was edited, hidden or restricted, after which an
     *                          older copy must not be shown any more
     * @param int    $changedAt the time of the last change
     */
    public function __construct(public string $current, public string $withdrawn, public int $changedAt)
    {
    }
}
