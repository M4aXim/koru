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

namespace Tests\Support;

use CodeIgniter\Shield\Entities\User;
use Koru\Entities\Forum;
use Koru\Entities\Topic;
use Koru\PostingRefusal;
use Koru\PostingRule;

/**
 * A site where the member named `newcomer` has a step to finish before they post.
 */
final class NameFirst implements PostingRule
{
    public function refuse(User $author, Forum $forum, ?Topic $topic): ?PostingRefusal
    {
        return $author->username === 'newcomer'
            ? new PostingRefusal('Choose a <display name> first.', 'https://example.com/profile?a=1&b=2', 'Choose one')
            : null;
    }
}
