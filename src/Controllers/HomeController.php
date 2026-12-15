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
        $only    = match ($tab) {
            'unanswered' => ['unanswered' => true],
            'mine'       => ['author' => auth()->id()],
            default      => [],
        };
        $topics  = model('TopicModel')->listLatest(array_keys($forums), $perPage + 1, $cursor, $only);
        $hasMore = count($topics) > $perPage;
        $topics  = array_slice($topics, 0, $perPage);

        foreach ($topics as $topic) {
            $topic->forum = $forums[$topic->forum_id];
        }

        $home  = url_to('koru-home');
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
            'topics'   => $topics,
            'tab'      => $tab,
            'tabs'     => $nav,
            'page'     => $cursor === null ? 1 : null,
            'pages'    => 1,
            'pageLink' => static fn (): string => $link($tab),
            'older'    => $older instanceof Topic ? $link($tab, $older) : null,
        ]);
    }
}
