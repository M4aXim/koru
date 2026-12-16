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
 * Why a member may not post.
 */
final readonly class PostingRefusal
{
    /**
     * @param string $message what they read, as text
     */
    public function __construct(public string $message)
    {
    }
}
