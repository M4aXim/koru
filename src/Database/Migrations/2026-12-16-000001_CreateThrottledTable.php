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
 * Who was throttled in the last day. See Koru\ThrottleLog.
 */
class CreateThrottledTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            // `guest:203.0.113.7`, `guest:2001:db8:1:2::/64` or `user:12`.
            'bucket'      => ['type' => 'varchar', 'constraint' => 50],
            'route_class' => ['type' => 'varchar', 'constraint' => 10],
            'refusals'    => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'created_at'  => ['type' => 'datetime'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('created_at');
        $this->forge->createTable('koru_throttled');
    }

    public function down(): void
    {
        $this->forge->dropTable('koru_throttled', true);
    }
}
