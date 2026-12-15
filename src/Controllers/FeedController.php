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

use Closure;
use CodeIgniter\Exceptions\PageNotFoundException;
use Koru\Entities\Topic;

/**
 * Lists topics from every forum the reader can see, by latest activity.
 */
abstract class FeedController extends BaseController
{
    /**
     * A page of the feed, as data for a view with the pager. `?before={topic ID}` lists the topics after that one.
     *
     * @param array{unanswered?: bool, author?: int|string, tag?: int} $only which topics, as for TopicModel::listLatest()
     * @param Closure(Topic|null): string                              $link the address of the page after a topic, or of
     *                                                                       the first one
     *
     * @return array<string, mixed>
     */
    protected function latest(array $only, Closure $link): array
    {
        $tree    = model('ForumModel')->tree();
        $forums  = model('ForumModel')->readableForums($tree);
        $cursor  = $this->cursor();
        $perPage = $this->config->topicsPerPage;
        // One row more than a page shows whether there are older topics.
        $topics  = model('TopicModel')->listLatest(array_keys($forums), $perPage + 1, $cursor, $only);
        $hasMore = count($topics) > $perPage;
        $topics  = array_slice($topics, 0, $perPage);

        foreach ($topics as $topic) {
            $topic->forum = $forums[$topic->forum_id];
        }

        model('TagModel')->loadFor($topics);

        $older = $hasMore ? end($topics) : null;

        return [
            // The rail's categories, from the tree already loaded.
            'categories' => array_values(array_filter($tree, static fn ($forum): bool => $forum->isCategory())),
            'topics'     => $topics,
            'page'       => $cursor === null ? 1 : null,
            'pages'      => 1,
            'pageLink'   => static fn (): string => $link(null),
            'older'      => $older instanceof Topic ? $link($older) : null,
        ];
    }

    /**
     * The topic `?before=` names, or null without one. A topic the reader can't see is no cursor, or paging from it
     * would show that it exists.
     */
    private function cursor(): ?Topic
    {
        $before = $this->request->getGet('before');

        if ($before === null) {
            return null;
        }

        $cursor = model('TopicModel')->findForReading((int) $before);

        if (! $cursor instanceof Topic) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $cursor;
    }
}
