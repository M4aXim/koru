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
        return $this->config->home === 'index' ? $this->categoryIndex() : $this->feed();
    }

    /**
     * The category index also has its own address when the home is the feed.
     */
    public function categoryIndex(): string
    {
        $tree = model('ForumModel')->tree();

        return $this->view('index', [
            'categories' => array_values(array_filter($tree, static fn ($forum): bool => $forum->isCategory())),
            // Forums at the top level, outside any category.
            'loose' => array_values(array_filter($tree, static fn ($forum): bool => ! $forum->isCategory())),
        ]);
    }

    /**
     * Topics from every forum the reader can see, by latest activity: all of them, with `?tab=unanswered` those
     * nobody has answered, or with `?tab=mine` a signed-in member's own. `?before={topic ID}` lists the topics after
     * that one.
     */
    private function feed(): string
    {
        $tabs = ['' => 'Koru.tabRecent', 'unanswered' => 'Koru.tabUnanswered'];

        if (auth()->loggedIn()) {
            $tabs['mine'] = 'Koru.tabMine';
        }

        $tab = $this->request->getGet('tab') ?? '';

        if (! is_string($tab) || ! isset($tabs[$tab])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $tree    = model('ForumModel')->tree();
        $forums  = model('ForumModel')->readableForums($tree);
        $cursor  = $this->cursor();
        $perPage = $this->config->topicsPerPage;
        $only    = match ($tab) {
            'unanswered' => ['unanswered' => true],
            'mine'       => ['author' => auth()->id()],
            default      => [],
        };
        // One row more than a page shows whether there are older topics.
        $topics  = model('TopicModel')->listLatest(array_keys($forums), $perPage + 1, $cursor, $only);
        $hasMore = count($topics) > $perPage;
        $topics  = array_slice($topics, 0, $perPage);

        foreach ($topics as $topic) {
            $topic->forum = $forums[$topic->forum_id];
        }

        $home = url_to('koru-home');
        $link = static function (string $tab, ?Topic $before = null) use ($home): string {
            $query = http_build_query(array_filter(['tab' => $tab, 'before' => $before?->id]));

            return $query === '' ? $home : "{$home}?{$query}";
        };
        $older = $hasMore ? end($topics) : null;
        $nav   = [];

        foreach ($tabs as $key => $label) {
            $nav[] = ['label' => lang($label), 'link' => $link($key), 'current' => $key === $tab];
        }

        return $this->view('home', [
            // The rail's categories, from the tree already loaded.
            'categories' => array_values(array_filter($tree, static fn ($forum): bool => $forum->isCategory())),
            'topics'     => $topics,
            'tab'        => $tab,
            'tabs'       => $nav,
            'page'       => $cursor === null ? 1 : null,
            'pages'      => 1,
            'pageLink'   => static fn (): string => $link($tab),
            'older'      => $older instanceof Topic ? $link($tab, $older) : null,
        ]);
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
