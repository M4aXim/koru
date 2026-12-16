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
 * Turns the source of posts in one format, their `body_format`, into what pages show. `Config\Koru::$renderers` names the
 * class of each format. It's made without constructor arguments.
 */
interface Renderer
{
    /**
     * Saved with each post as `render_version`. Raise it when the same source gives other HTML than before, so that the
     * posts rendered by an older version can be found.
     */
    public function version(): int;

    /**
     * Runs once, when a post is saved. Pages print the HTML as it is, so nothing in it may come from the source unescaped.
     * That includes `{`, as CodeIgniter fills in its CSP placeholders, such as `{csp-script-nonce}`, anywhere on a page.
     */
    public function render(string $source): Rendered;
}
