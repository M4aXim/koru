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
 * Why a member may not post, and where they can do something about it. Pages escape all of it.
 */
final readonly class PostingRefusal
{
    /**
     * @param string      $message what they read
     * @param string|null $link    the address of a page that helps, such as their profile
     * @param string|null $label   the link's text; the address itself if left out
     */
    public function __construct(public string $message, public ?string $link = null, public ?string $label = null)
    {
    }
}
