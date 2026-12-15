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

namespace Koru\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Koru\Database\Recounter;

class Recount extends BaseCommand
{
    protected $group       = 'Koru';
    protected $name        = 'koru:recount';
    protected $description = 'Rebuilds every forum, topic and member counter, and the last-post pointers, from the posts.';

    public function run(array $params): int
    {
        (new Recounter(db_connect()))->run();

        CLI::write((string) lang('Koru.countersRebuilt'), 'green');

        return EXIT_SUCCESS;
    }
}
