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
use Koru\Entities\Forum;
use Koru\Entities\Topic;

class TopicsController extends BaseController
{
    /**
     * A page of a topic's posts. Any other spelling of the address, such as an old slug, redirects to the canonical one.
     *
     * @param string $key  the topic's ID and slug, such as `42-hello-there`
     * @param string $page the page number; page 1 has none
     */
    public function show(string $key, string $page = '1'): RedirectResponse|string
    {
        $topic = model('TopicModel')->findForReading((int) $key);
        $forum = $topic instanceof Topic ? model('ForumModel')->find($topic->forum_id) : null;
        $page  = (int) $page;

        if (! $forum instanceof Forum) {
            throw PageNotFoundException::forPageNotFound();
        }

        $perPage = $this->config->postsPerPage;
        $pages   = Topic::pageOf($topic->last_position ?? 1, $perPage);

        if ($page < 1 || $page > $pages) {
            throw PageNotFoundException::forPageNotFound();
        }

        $canonical = $topic->link($page);

        if (current_url() !== $canonical) {
            return redirect()->to($canonical, 301);
        }

        return $this->view('topic', [
            'forum'    => $forum,
            'topic'    => $topic,
            'posts'    => model('PostModel')->onPage($topic->id, $page, $perPage),
            'page'     => $page,
            'pages'    => $pages,
            'pageLink' => $topic->link(...),
        ]);
    }
}
