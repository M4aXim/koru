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

namespace Koru\Models;

use CodeIgniter\Model;
use Koru\Entities\Topic;

class TopicModel extends Model
{
    protected $table          = 'koru_topics';
    protected $returnType     = Topic::class;
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;

    /**
     * A forum's published topics, pinned ones first, then by latest activity. Reads the
     * (forum_id, visibility, is_pinned, last_posted_at, id) index in order.
     *
     * @return list<Topic>
     */
    public function listForForum(int $forumId, int $limit): array
    {
        return $this->where('forum_id', $forumId)
            ->where('visibility', 'published')
            ->orderBy('is_pinned', 'DESC')
            ->orderBy('last_posted_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($limit);
    }
}
