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
use Koru\Entities\Post;
use Koru\Entities\Topic;

class PostsController extends BaseController
{
    /**
     * A post's permalink: redirects to the topic page that holds it, at the post. The redirect is temporary, because
     * changing `postsPerPage` moves posts to other pages.
     */
    public function show(string $id): RedirectResponse
    {
        $post = model('PostModel')->findForPermalink((int) $id);

        if (! $post instanceof Post) {
            throw PageNotFoundException::forPageNotFound();
        }

        $topic = new Topic(['id' => $post->topic_id, 'slug' => $post->topic_slug]);
        $page  = Topic::pageOf($post->position, $this->config->postsPerPage);

        return redirect()->to($topic->link($page) . '#p' . $post->id);
    }
}
