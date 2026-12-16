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
 * What cached pages are checked against. See Koru\PageVersions.
 */
class CreatePageVersionsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            // `everything`, `lists` or `topic:12`.
            'scope'     => ['type' => 'varchar', 'constraint' => 20],
            'version'   => ['type' => 'varchar', 'constraint' => 16],
            'withdrawn' => ['type' => 'varchar', 'constraint' => 16, 'default' => ''],
            // A Unix timestamp, as a Last-Modified header needs no time zone.
            'changed_at' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey('scope');
        $this->forge->createTable('koru_page_versions');
    }

    public function down(): void
    {
        $this->forge->dropTable('koru_page_versions', true);
    }
}
