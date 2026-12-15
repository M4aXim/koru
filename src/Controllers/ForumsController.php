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

class ForumsController extends BaseController
{
    /**
     * A forum's topics. `?page=N` reaches the first `maxTopicListPage` pages; past them, `?before={topic ID}` lists
     * the topics after that one.
     *
     * @param string $key the forum's ID and slug, such as `12-plugins`
     */
    public function show(string $key): RedirectResponse|string
    {
        $forum = model('ForumModel')->findReadable((int) $key);

        if (! $forum instanceof Forum) {
            throw PageNotFoundException::forPageNotFound();
        }

        $redirect = $this->redirectToCanonical($forum->link());

        if ($redirect instanceof RedirectResponse) {
            return $redirect;
        }

        $before = $this->request->getGet('before');
        $page   = $before === null ? (int) ($this->request->getGet('page') ?? 1) : null;
        // One row more than a page shows whether there are older topics.
        $topics = $page === null ? $this->topicsBefore($forum, (int) $before) : $this->topicsOnPage($forum, $page);

        $perPage = $this->config->topicsPerPage;
        $hasMore = count($topics) > $perPage;
        $topics  = array_slice($topics, 0, $perPage);
        model('TagModel')->loadFor($topics);
        // Past the numbered pages, the cursor takes over.
        $older = $hasMore && ($page === null || $page === $this->config->maxTopicListPage) ? end($topics) : null;

        return $this->view('forum', [
            'forum'    => $forum,
            'topics'   => $topics,
            'page'     => $page,
            'pages'    => $this->numberedPages($forum, $page, $hasMore),
            'pageLink' => $forum->link(...),
            'older'    => $older instanceof Topic ? $forum->linkBefore($older) : null,
        ]);
    }

    /**
     * A page and one topic more, after the forum's topic `$topicId`.
     *
     * @return list<Topic>
     */
    private function topicsBefore(Forum $forum, int $topicId): array
    {
        $cursor = model('TopicModel')->findForReading($topicId);

        if (! $cursor instanceof Topic || $cursor->forum_id !== $forum->id) {
            throw PageNotFoundException::forPageNotFound();
        }

        return model('TopicModel')->listForForum($forum->id, $this->config->topicsPerPage + 1, before: $cursor);
    }

    /**
     * Numbered page `$page` and one topic more.
     *
     * @return list<Topic>
     */
    private function topicsOnPage(Forum $forum, int $page): array
    {
        if ($page < 1 || $page > $this->config->maxTopicListPage) {
            throw PageNotFoundException::forPageNotFound();
        }

        $perPage = $this->config->topicsPerPage;
        $topics  = model('TopicModel')->listForForum($forum->id, $perPage + 1, ($page - 1) * $perPage);

        if ($topics === [] && $page > 1) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $topics;
    }

    /**
     * How many numbered page links to show: enough for the forum's topic count, and at least one past the current
     * page when there is more, but never past the depth limit.
     */
    private function numberedPages(Forum $forum, ?int $page, bool $hasMore): int
    {
        $pages = (int) ceil($forum->topic_count / $this->config->topicsPerPage);

        if ($page !== null) {
            $pages = max($pages, $page + ($hasMore ? 1 : 0));
        }

        return max(1, min($pages, $this->config->maxTopicListPage));
    }
}
