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
use Koru\Entities\Forum;
use Koru\Entities\Post;

class PostModel extends Model
{
    protected $table          = 'koru_posts';
    protected $returnType     = Post::class;
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;

    /**
     * A post a reader can see, in a topic and forum they can see, with the topic's slug as `topic_slug`.
     */
    public function findForPermalink(int $id): ?Post
    {
        Readable::topics(Readable::posts($this->builder(), $this->table), 'topic')
            ->select("{$this->table}.id, {$this->table}.topic_id, {$this->table}.position, topic.slug AS topic_slug, topic.forum_id AS topic_forum_id")
            ->join('koru_topics topic', "topic.id = {$this->table}.topic_id");
        $post = $this->find($id);

        return $post instanceof Post && model(ForumModel::class)->findReadable((int) $post->topic_forum_id) instanceof Forum ? $post : null;
    }

    /**
     * The published posts on page `$page` of a topic: positions (page − 1) × per + 1 to page × per. A seek on the
     * unique (topic_id, position) index, with no OFFSET. Only the columns a topic page shows, so the source and plain
     * text copies of each body stay in the database.
     *
     * @return list<Post>
     */
    public function onPage(int $topicId, int $page, int $perPage): array
    {
        Readable::posts($this->builder(), $this->table);

        return $this->select('id, topic_id, user_id, author_name, position, body_html, created_at, edited_at')
            ->where('topic_id', $topicId)
            ->where('position >', ($page - 1) * $perPage)
            ->where('position <=', $page * $perPage)
            ->orderBy('position')
            ->findAll();
    }
}
