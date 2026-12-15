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
 * Topics, their posts and each member's forum stats. IDs can be set explicitly, `user_id` can be null with the
 * author's name kept on the row, and `visibility` has MyBB's three states, so a MyBB import fits without changes.
 */
class CreateTopicTables extends Migration
{
    public function up(): void
    {
        $this->createTopics();
        $this->createPosts();
        $this->createUserStats();
    }

    public function down(): void
    {
        $this->forge->dropTable('koru_user_stats', true);
        $this->forge->dropTable('koru_posts', true);
        $this->forge->dropTable('koru_topics', true);
    }

    private function createTopics(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'forum_id'       => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'user_id'        => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'author_name'    => ['type' => 'varchar', 'constraint' => 255],
            'title'          => ['type' => 'varchar', 'constraint' => 255],
            'slug'           => ['type' => 'varchar', 'constraint' => 255],
            'status'         => ['type' => 'varchar', 'constraint' => 10, 'default' => 'open'],
            'is_pinned'      => ['type' => 'tinyint', 'constraint' => 1, 'default' => 0],
            'visibility'     => ['type' => 'varchar', 'constraint' => 10, 'default' => 'published'],
            'first_post_id'  => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'last_post_id'   => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'last_poster_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            // Never null, so every driver sorts topic lists the same way.
            'last_posted_at' => ['type' => 'datetime'],
            'reply_count'    => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'view_count'     => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'reaction_count' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'answer_post_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            // Every driver knows `double precision`; MySQL's FLOAT is single precision.
            'hot_score'  => ['type' => 'double precision', 'default' => 0],
            'has_poll'   => ['type' => 'tinyint', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'datetime', 'null' => true],
            'updated_at' => ['type' => 'datetime', 'null' => true],
            'deleted_at' => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['forum_id', 'visibility', 'is_pinned', 'last_posted_at', 'id']);
        $this->forge->addKey(['visibility', 'last_posted_at', 'id']);
        $this->forge->addKey(['visibility', 'hot_score', 'id']);
        $this->forge->addKey(['visibility', 'answer_post_id', 'reply_count', 'last_posted_at']);
        // For counting a member's topics.
        $this->forge->addKey('user_id');
        $this->forge->createTable('koru_topics');
    }

    private function createPosts(): void
    {
        // MySQL's TEXT holds only 64 KB, too little for a long post's HTML; other drivers have no MEDIUMTEXT.
        $body = $this->db->getPlatform() === 'MySQLi' ? 'mediumtext' : 'text';

        $this->forge->addField([
            'id'          => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'topic_id'    => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'forum_id'    => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'user_id'     => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'author_name' => ['type' => 'varchar', 'constraint' => 255],
            // The post's number within its topic. The opening post is 1. A page of the topic is a range of these.
            'position'         => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'reply_to_post_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'body_source'      => ['type' => $body],
            'body_format'      => ['type' => 'varchar', 'constraint' => 20, 'default' => 'markdown'],
            'body_html'        => ['type' => $body],
            'body_text'        => ['type' => $body],
            'render_version'   => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'reactions'        => ['type' => 'text', 'null' => true],
            // Long enough for any IPv6 address in text form.
            'ip_address'  => ['type' => 'varchar', 'constraint' => 45, 'null' => true],
            'visibility'  => ['type' => 'varchar', 'constraint' => 10, 'default' => 'published'],
            'edited_by'   => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'edited_at'   => ['type' => 'datetime', 'null' => true],
            'edit_reason' => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'datetime', 'null' => true],
            'updated_at'  => ['type' => 'datetime', 'null' => true],
            'deleted_at'  => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['topic_id', 'position']);
        $this->forge->addKey('user_id');
        $this->forge->createTable('koru_posts');
    }

    /**
     * Kept out of Shield's users table. A row appears once a member does something the forum counts.
     */
    private function createUserStats(): void
    {
        $this->forge->addField([
            'user_id'            => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'topic_count'        => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'post_count'         => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'reactions_received' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'reactions_given'    => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'answers'            => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'trust_level'        => ['type' => 'tinyint', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'days_visited'       => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'last_posted_at'     => ['type' => 'datetime', 'null' => true],
            'read_cutoff_at'     => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('user_id');
        $this->forge->createTable('koru_user_stats');
    }
}
