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

namespace Koru\Policies;

use CodeIgniter\Shield\Entities\User;
use Koru\Entities\Forum;

class ForumPolicy
{
    public function __construct(private readonly ForumAccess $access)
    {
    }

    public function view(?User $user, Forum $forum): bool
    {
        return $this->access->allows($user, 'view', $forum->id);
    }

    /**
     * Whether the user may start a topic: only a member who isn't banned, in an open forum, not a category or link.
     */
    public function start(?User $user, Forum $forum): bool
    {
        return $user instanceof User && ! $user->isBanned() && $forum->type === 'forum' && $forum->is_open && $this->access->allows($user, 'start', $forum->id);
    }
}
