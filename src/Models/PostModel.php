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
use Koru\Authors;
use Koru\Entities\Post;
use Koru\Entities\Topic;

class PostModel extends Model
{
    protected $table            = 'koru_posts';
    protected $returnType       = Post::class;
    protected $useTimestamps    = true;
    protected $useSoftDeletes   = true;
    protected $allowedFields    = [
        'topic_id', 'forum_id', 'user_id', 'author_name', 'position', 'body_source', 'body_format', 'body_html', 'body_text', 'render_version',
        'ip_address', 'created_at',
    ];
    protected $afterInsert      = ['bumpAfterInsert'];
    protected $afterInsertBatch = ['bumpAfterInsert'];
    protected $afterUpdate      = ['bumpAfterChange'];
    protected $afterUpdateBatch = ['bumpAfterChange'];
    protected $afterDelete      = ['bumpAfterChange'];

    /**
     * A post a reader can see, in a topic and forum they can see, with the topic's slug as `topic_slug`.
     */
    public function findForPermalink(int $id): ?Post
    {
        Readable::published($this->builder(), $this->table)->select('id, topic_id, position');
        $post  = $this->find($id);
        $topic = $post instanceof Post ? model('TopicModel')->findForReading($post->topic_id) : null;

        if (! $topic instanceof Topic) {
            return null;
        }

        $post->topic_slug = $topic->slug;

        return $post;
    }

    /**
     * The published posts on page `$page` of a topic: positions (page − 1) × per + 1 to page × per. A seek on the
     * unique (topic_id, position) index, with no OFFSET. Only the columns a topic page shows, so the source and plain
     * text copies of each body stay in the database. Each has its `author`.
     *
     * @return list<Post>
     */
    public function onPage(int $topicId, int $page, int $perPage): array
    {
        Readable::published($this->builder(), $this->table);

        return Authors::loadFor($this->select('id, topic_id, user_id, author_name, position, body_html, created_at, edited_at')
            ->where('topic_id', $topicId)
            ->where('position >', ($page - 1) * $perPage)
            ->where('position <=', $page * $perPage)
            ->orderBy('position')
            ->findAll());
    }

    /**
     * Gives the pages of the topics that got posts a new version.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function bumpAfterInsert(array $event): array
    {
        // A batch has a list of rows.
        $rows = isset($event['data']['topic_id']) ? [$event['data']] : (array) $event['data'];

        service('pageVersions')->topicsChanged(array_column($rows, 'topic_id'), added: true);

        return $event;
    }

    /**
     * Gives the pages of the saved or deleted posts' topics a new version.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function bumpAfterChange(array $event): array
    {
        $ids    = (array) ($event['id'] ?? []);
        $topics = $ids === [] || isset($event['data']['topic_id']) ? [] : $this->db->table($this->table)->distinct()->select('topic_id')->whereIn('id', $ids)->get()->getResultArray();

        // An update by where(), or of a batch, doesn't say which posts, and those moved or purged no longer say from
        // which topic.
        if ($topics === []) {
            service('pageVersions')->everythingChanged();
        } else {
            service('pageVersions')->topicsChanged(array_column($topics, 'topic_id'));
        }

        return $event;
    }
}
