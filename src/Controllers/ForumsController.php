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
use Koru\Entities\Forum;

class ForumsController extends BaseController
{
    /**
     * A forum's topics.
     *
     * @param string $key the forum's ID and slug, such as `12-plugins`
     */
    public function show(string $key): string
    {
        $forum = model('ForumModel')->find((int) $key);

        if (! $forum instanceof Forum || $forum->isCategory() || $forum->isLink()) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->view('forum', [
            'forum'  => $forum,
            'topics' => model('TopicModel')->listForForum($forum->id, $this->config->topicsPerPage),
        ]);
    }
}
