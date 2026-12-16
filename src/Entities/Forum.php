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

/**
 * A node of the forum tree: a category, a forum or a link forum.
 *
 * @property int         $id
 * @property bool        $is_open
 * @property string|null $link_url
 * @property string      $slug
 * @property string      $type
 */
class Forum extends Entity
{
    /**
     * The forums under this one, in order, when the tree was loaded by ForumModel::tree().
     *
     * @var list<Forum>
     */
    public array $children = [];

    protected $casts = [
        'id'          => 'int',
        'parent_id'   => '?int',
        'position'    => 'int',
        'depth'       => 'int',
        'is_open'     => 'bool',
        'topic_count' => 'int',
        'post_count'  => 'int',
    ];
    protected $dates = ['last_posted_at', 'created_at', 'updated_at', 'deleted_at'];

    public function isCategory(): bool
    {
        return $this->type === 'category';
    }

    public function isLink(): bool
    {
        return $this->type === 'link';
    }

    /**
     * Where the forum goes: its page, or a link forum's address. A category has no page. Page 1 has no page number.
     */
    public function link(int $page = 1): ?string
    {
        if ($this->isCategory()) {
            return null;
        }

        if ($this->isLink()) {
            return (string) $this->link_url;
        }

        $url = $this->pageUrl();

        return $page === 1 ? $url : $url . '?page=' . $page;
    }

    /**
     * The ID of the category's section on the index, for a `#` link to it.
     */
    public function anchor(): string
    {
        return 'koru-category-' . $this->id;
    }

    /**
     * The forum's topics after `$topic`, past the numbered pages.
     */
    public function linkBefore(Topic $topic): string
    {
        return $this->pageUrl() . '?before=' . $topic->id;
    }

    /**
     * The page to start a topic on, which also takes the form.
     */
    public function newTopicLink(): string
    {
        return url_to('koru-topic-new', $this->key());
    }

    private function pageUrl(): string
    {
        return url_to('koru-forum', $this->key());
    }

    private function key(): string
    {
        return $this->id . '-' . $this->slug;
    }
}
