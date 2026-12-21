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

class HomeController extends FeedController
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

        $canonical = url_to($this->config->home === 'index' ? 'koru-home' : 'koru-category-index');

        return $this->view('index', $canonical, [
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

        $only = match ($tab) {
            'unanswered' => ['unanswered' => true],
            'mine'       => ['author' => auth()->id()],
            default      => [],
        };
        $home = url_to('koru-home');
        $link = static function (string $tab, ?Topic $before = null) use ($home): string {
            $query = http_build_query(array_filter(['tab' => $tab, 'before' => $before?->id]));

            return $query === '' ? $home : "{$home}?{$query}";
        };
        $nav = [];

        foreach ($tabs as $key => $label) {
            $nav[] = ['label' => lang($label), 'link' => $link($key), 'current' => $key === $tab, 'filtered' => $key !== ''];
        }

        return $this->view('home', $home, [
            'tab'      => $tab,
            'tabs'     => $nav,
            'filtered' => $tab !== '',
        ] + $this->latest($only, static fn (?Topic $before): string => $link($tab, $before)));
    }
}
