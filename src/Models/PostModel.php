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
use Koru\Entities\Post;

class PostModel extends Model
{
    protected $table          = 'koru_posts';
    protected $returnType     = Post::class;
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;

    /**
     * The published posts on page `$page` of a topic: positions (page − 1) × per + 1 to page × per. A seek on the
     * unique (topic_id, position) index, with no OFFSET.
     *
     * @return list<Post>
     */
    public function onPage(int $topicId, int $page, int $perPage): array
    {
        return $this->where('topic_id', $topicId)
            ->where('position >', ($page - 1) * $perPage)
            ->where('position <=', $page * $perPage)
            ->where('visibility', 'published')
            ->orderBy('position')
            ->findAll();
    }
}
