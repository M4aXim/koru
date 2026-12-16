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
 * A guest's page as GuestCache keeps it.
 */
final readonly class CachedPage
{
    public function __construct(public string $body, public string $type, public PageVersion $version, public int $builtAt)
    {
    }
}
