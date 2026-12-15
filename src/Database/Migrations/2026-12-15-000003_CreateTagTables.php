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

namespace Koru\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tags and the topics that carry them. MyBB thread prefixes can be imported as tags.
 */
class CreateTagTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'   => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'varchar', 'constraint' => 50],
            'slug' => ['type' => 'varchar', 'constraint' => 30],
            // A hex colour, such as `#2fa568`.
            'color' => ['type' => 'varchar', 'constraint' => 7, 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('slug');
        $this->forge->createTable('koru_tags');

        $this->forge->addField([
            'topic_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'tag_id'   => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey(['topic_id', 'tag_id']);
        // For a tag's topics.
        $this->forge->addKey(['tag_id', 'topic_id']);
        $this->forge->createTable('koru_topic_tags');
    }

    public function down(): void
    {
        $this->forge->dropTable('koru_topic_tags', true);
        $this->forge->dropTable('koru_tags', true);
    }
}
