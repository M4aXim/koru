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
     * A published post in a published topic, with the topic's slug as `topic_slug`.
     */
    public function findForPermalink(int $id): ?Post
    {
        $topics = $this->db->prefixTable('koru_topics');

        return $this->select("{$this->table}.id, {$this->table}.topic_id, {$this->table}.position, topic.slug AS topic_slug")
            ->join("{$topics} topic", "topic.id = {$this->table}.topic_id")
            ->where("{$this->table}.visibility", 'published')
            ->where('topic.visibility', 'published')
            ->where('topic.deleted_at', null)
            ->find($id);
    }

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
