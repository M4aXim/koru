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
     * Where the forum's title links to: the outside address of a link forum, otherwise the forum's page.
     */
    public function url(): string
    {
        if ($this->isLink()) {
            return (string) $this->link_url;
        }

        return site_url(trim(config('Koru')->routePrefix, '/') . "/f/{$this->id}-{$this->slug}");
    }
}
