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

namespace Config;

/**
 * Points the test run at CodeIgniter's stand-in app inside vendor.
 */
class Paths
{
    public string $systemDirectory   = __DIR__ . '/../../../vendor/codeigniter4/framework/system';
    public string $appDirectory      = __DIR__ . '/../../../vendor/codeigniter4/framework/app';
    public string $writableDirectory = __DIR__ . '/../../../vendor/codeigniter4/framework/writable';
    public string $testsDirectory    = __DIR__ . '/../..';
    public string $viewDirectory     = __DIR__ . '/../../../vendor/codeigniter4/framework/app/Views';
}
