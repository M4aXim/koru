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
 * @property string|null $color a hex colour, such as `#2fa568`
 * @property int         $id
 * @property string      $name
 * @property string      $slug
 */
class Tag extends Entity
{
    protected $casts = ['id' => 'int'];

    /**
     * The page of the tag's topics, or with `$before`, of those after that topic.
     */
    public function link(?Topic $before = null): string
    {
        $url = url_to('koru-tag', $this->slug);

        return $before instanceof Topic ? "{$url}?before={$before->id}" : $url;
    }
}
