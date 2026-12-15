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
 * @property string      $body_html      rendered when the post was saved, and already safe to print
 * @property int         $id
 * @property int         $position
 * @property int|null    $topic_forum_id the topic's forum, when loaded by PostModel::findForPermalink()
 * @property int         $topic_id
 * @property string|null $topic_slug     the topic's slug, when loaded by PostModel::findForPermalink()
 */
class Post extends Entity
{
    protected $casts = [
        'id'             => 'int',
        'topic_id'       => 'int',
        'forum_id'       => 'int',
        'user_id'        => '?int',
        'position'       => 'int',
        'topic_forum_id' => '?int',
    ];
    protected $dates = ['edited_at', 'created_at', 'updated_at', 'deleted_at'];
}
