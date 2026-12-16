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

namespace Koru\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Koru\Entities\Tag;

class TagsController extends FeedController
{
    /**
     * The topics with the tag, from every forum the reader can see, by latest activity.
     */
    public function show(string $slug): RedirectResponse|string
    {
        $tag = model('TagModel')->where('slug', $slug)->first();

        if (! $tag instanceof Tag) {
            throw PageNotFoundException::forPageNotFound();
        }

        // Some databases match a slug in any letter case.
        return $this->redirectToCanonical($tag->link())
            ?? $this->view('tag', $tag->link(), ['tag' => $tag] + $this->latest(['tag' => $tag->id], $tag->link(...)));
    }
}
