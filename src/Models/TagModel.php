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
use Koru\Entities\Tag;

/**
 * The tags, which admins manage, and the topics that carry them.
 */
class TagModel extends Model
{
    protected $table      = 'koru_tags';
    protected $returnType = Tag::class;
}
