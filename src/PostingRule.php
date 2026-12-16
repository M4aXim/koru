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

namespace Koru;

use CodeIgniter\Shield\Entities\User;
use Koru\Entities\Forum;
use Koru\Entities\Topic;

/**
 * A site's own say in who may post, such as only members who chose a display name. Name your class in
 * `Config\Koru::$postingRule`. It's made without constructor arguments.
 */
interface PostingRule
{
    /**
     * Asked when Koru itself would let the member post: each time they open a page with the form, and again when they send
     * it.
     *
     * @param Topic|null $topic the topic they reply to, or null when they start one
     *
     * @return PostingRefusal|null why they may not, or null when they may
     */
    public function refuse(User $author, Forum $forum, ?Topic $topic): ?PostingRefusal;
}
