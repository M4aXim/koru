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
use Koru\Entities\Topic;

/**
 * A topic is viewed by whoever may view its forum, so there is no `view` here: see TopicModel::findForReading().
 */
class TopicPolicy
{
    public function __construct(private readonly ForumAccess $access)
    {
    }

    /**
     * Whether the user may reply: only a member who isn't banned, to a topic that isn't locked.
     */
    public function reply(?User $user, Topic $topic): bool
    {
        return $user instanceof User && ! $user->isBanned() && $topic->status === 'open' && $this->access->allows($user, 'reply', $topic->forum_id);
    }
}
