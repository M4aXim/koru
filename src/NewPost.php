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

/**
 * What a member posts, for Posting to save.
 */
final readonly class NewPost
{
    /**
     * @param string $body Markdown
     */
    public function __construct(public User $author, public string $body, public string $ipAddress)
    {
    }
}
