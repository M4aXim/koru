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

namespace Koru\Rendering;

/**
 * A post's body, rendered.
 */
final readonly class Rendered
{
    /**
     * @param string $html safe to print
     * @param string $text the same without markup, for search. Not HTML: a `<` in it is the author's, so escape it.
     */
    public function __construct(public string $html, public string $text)
    {
    }
}
