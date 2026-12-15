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
use Koru\Entities\Topic;

class HomeController extends BaseController
{
    /**
     * The feed of recent discussions, or the category index, as `Config\Koru::$home` says.
     */
    public function index(): string
    {
        if ($this->config->home !== 'index') {
            return $this->feed();
        }

        $tree = model('ForumModel')->tree();

        return $this->view('index', [
            'categories' => array_values(array_filter($tree, static fn ($forum): bool => $forum->isCategory())),
            // Forums at the top level, outside any category.
            'loose' => array_values(array_filter($tree, static fn ($forum): bool => ! $forum->isCategory())),
        ]);
    }

    /**
     * Topics from every forum the reader can see, by latest activity. `?before={topic ID}` lists the topics after
     * that one.
     */
    private function feed(): string
    {
        $forums = model('ForumModel')->readableForums();
        $before = $this->request->getGet('before');
        $cursor = null;

        if ($before !== null) {
            $cursor = model('TopicModel')->findForReading((int) $before);

            if (! $cursor instanceof Topic) {
                throw PageNotFoundException::forPageNotFound();
            }
        }

        $perPage = $this->config->topicsPerPage;
        // One row more than a page shows whether there are older topics.
        $topics  = model('TopicModel')->listLatest(array_keys($forums), $perPage + 1, $cursor);
        $hasMore = count($topics) > $perPage;
        $topics  = array_slice($topics, 0, $perPage);

        foreach ($topics as $topic) {
            $topic->forum = $forums[$topic->forum_id];
        }

        $home  = url_to('koru-home');
        $older = $hasMore ? end($topics) : null;

        return $this->view('home', [
            'topics'   => $topics,
            'page'     => $cursor === null ? 1 : null,
            'pages'    => 1,
            'pageLink' => static fn (): string => $home,
            'older'    => $older instanceof Topic ? "{$home}?before={$older->id}" : null,
        ]);
    }
}
