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
 * Categories, forums and link forums share one tree, as MyBB's forums do, so an import keeps its IDs.
 */
class CreateForumTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'parent_id'      => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'type'           => ['type' => 'varchar', 'constraint' => 10, 'default' => 'forum'],
            'title'          => ['type' => 'varchar', 'constraint' => 255],
            'slug'           => ['type' => 'varchar', 'constraint' => 255],
            'description'    => ['type' => 'text', 'null' => true],
            'icon'           => ['type' => 'varchar', 'constraint' => 50, 'null' => true],
            'color'          => ['type' => 'varchar', 'constraint' => 20, 'null' => true],
            'link_url'       => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            'position'       => ['type' => 'int', 'constraint' => 11, 'default' => 0],
            // The IDs from the root down, such as `/3/12/`, so a subtree is one prefix match.
            'path'           => ['type' => 'varchar', 'constraint' => 255, 'default' => ''],
            'depth'          => ['type' => 'tinyint', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'is_open'        => ['type' => 'tinyint', 'constraint' => 1, 'default' => 1],
            'topic_count'    => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'post_count'     => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'last_post_id'   => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'last_posted_at' => ['type' => 'datetime', 'null' => true],
            'created_at'     => ['type' => 'datetime', 'null' => true],
            'updated_at'     => ['type' => 'datetime', 'null' => true],
            'deleted_at'     => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['parent_id', 'position']);
        $this->forge->addKey('path');
        $this->forge->createTable('koru_forums');

        // No row for a forum and group means the forum inherits from its parent, then the defaults.
        $this->forge->addField([
            'forum_id'  => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'group'     => ['type' => 'varchar', 'constraint' => 255],
            'can_view'  => ['type' => 'tinyint', 'constraint' => 1, 'default' => 1],
            'can_start' => ['type' => 'tinyint', 'constraint' => 1, 'default' => 1],
            'can_reply' => ['type' => 'tinyint', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addPrimaryKey(['forum_id', 'group']);
        $this->forge->addForeignKey('forum_id', 'koru_forums', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('koru_forum_access');
    }

    public function down(): void
    {
        $this->forge->dropTable('koru_forum_access', true);
        $this->forge->dropTable('koru_forums', true);
    }
}
