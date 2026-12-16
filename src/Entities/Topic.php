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

namespace Koru\Entities;

use CodeIgniter\Entity\Entity;
use Koru\Author;

/**
 * @property string   $author_name   the author's name when they started the topic; pages show `author`
 * @property int      $forum_id
 * @property int      $id
 * @property bool     $is_pinned
 * @property int|null $last_position the last post's position, when loaded by TopicModel::findForReading()
 * @property string   $slug
 * @property string   $status        `open` or `locked`
 * @property int|null $user_id
 */
class Topic extends Entity
{
    /**
     * How to show who started it, when loaded by one of TopicModel's lists.
     */
    public ?Author $author = null;

    /**
     * The topic's forum, when loaded by TopicModel::findForReading().
     */
    public ?Forum $forum = null;

    /**
     * The topic's tags by name, when loaded by TagModel::loadFor(), as TopicModel's lists are.
     *
     * @var list<Tag>
     */
    public array $tags = [];

    protected $casts = [
        'id'            => 'int',
        'forum_id'      => 'int',
        'user_id'       => '?int',
        'is_pinned'     => 'bool',
        'reply_count'   => 'int',
        'view_count'    => 'int',
        'last_position' => '?int',
    ];
    protected $dates = ['last_posted_at', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * The topic's canonical address. Page 1 has no page number.
     */
    public function link(int $page = 1): string
    {
        return $page === 1 ? url_to('koru-topic', $this->key()) : url_to('koru-topic-page', $this->key(), $page);
    }

    /**
     * Where the reply form posts to.
     */
    public function replyLink(): string
    {
        return url_to('koru-reply', $this->key());
    }

    private function key(): string
    {
        return $this->id . '-' . $this->slug;
    }

    /**
     * The page of a topic that the post at `$position` falls on.
     */
    public static function pageOf(int $position, int $perPage): int
    {
        return max(1, (int) ceil($position / $perPage));
    }
}
