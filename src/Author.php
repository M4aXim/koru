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
 * How pages show who wrote a topic or post. They escape all of it.
 */
final readonly class Author
{
    /**
     * @param string       $name   at most 255 characters
     * @param list<string> $badges short labels next to the name on their posts, such as `Staff`
     */
    public function __construct(public string $name, public array $badges = [])
    {
    }
}
