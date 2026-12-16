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

class Pressure extends BaseCommand
{
    protected $group       = 'Koru';
    protected $name        = 'koru:pressure';
    protected $description = 'Switches pressure mode on or off, or shows whether it is on. Guests then get only cached pages.';
    protected $usage       = 'koru:pressure on|off|status';
    protected $arguments   = ['on|off|status' => 'What to do.'];

    public function run(array $params): int
    {
        $pressure = service('pressureMode');

        switch ($params[0] ?? 'status') {
            case 'on':
                $pressure->switchOn();
                break;

            case 'off':
                $pressure->switchOff();
                break;

            case 'status':
                break;

            default:
                CLI::error('php spark ' . $this->usage);

                return EXIT_USER_INPUT;
        }

        CLI::write($pressure->describe(), $pressure->isOn() ? 'yellow' : 'green');

        return EXIT_SUCCESS;
    }
}
