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

/*
 * Boots CodeIgniter's stand-in app (vendor/codeigniter4/framework/app) with
 * Bonfire on top, the way Bonfire's own test suite does.
 */

use Bonfire\Core\Namespaces;
use CodeIgniter\Config\DotEnv;
use Config\Autoload;
use Config\Modules;
use Config\Paths;
use Config\Services;

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

$_SERVER['CI_ENVIRONMENT'] = 'testing';
define('ENVIRONMENT', 'testing');
define('CI_DEBUG', true);

$root = realpath(rtrim(getcwd(), '\\/ ')) . DIRECTORY_SEPARATOR;

require $root . 'tests/_support/Config/Paths.php';
$paths = new Paths();

// Path constants the framework expects; directories get a trailing separator
foreach ([
    'HOMEPATH'    => $root,
    'CONFIGPATH'  => $root . 'tests/_support/Config',
    'PUBLICPATH'  => $root . 'vendor/codeigniter4/framework/public',
    'APPPATH'     => $paths->appDirectory,
    'WRITEPATH'   => $paths->writableDirectory,
    'SYSTEMPATH'  => $paths->systemDirectory,
    'ROOTPATH'    => $paths->appDirectory . '/..',
    'CIPATH'      => $paths->systemDirectory . '/..',
    'FCPATH'      => $root . 'vendor/codeigniter4/framework/public',
    'TESTPATH'    => $root . 'tests',
    'SUPPORTPATH' => $root . 'tests/_support',
    'VENDORPATH'  => $root . 'vendor',
] as $name => $dir) {
    define($name, realpath($dir) . DIRECTORY_SEPARATOR);
}

define('COMPOSER_PATH', realpath($root . 'vendor/autoload.php'));
define('ADMIN_AREA', 'admin');

require_once APPPATH . 'Common.php';
require_once SYSTEMPATH . 'Common.php';

$_SERVER['app.baseURL'] ??= 'http://example.com/';

require_once SYSTEMPATH . 'Config/AutoloadConfig.php';
require_once APPPATH . 'Config/Autoload.php';
require_once APPPATH . 'Config/Constants.php';
require_once SYSTEMPATH . 'Modules/Modules.php';
require_once APPPATH . 'Config/Modules.php';

require_once SYSTEMPATH . 'Autoloader/Autoloader.php';
require_once SYSTEMPATH . 'Config/BaseService.php';
require_once SYSTEMPATH . 'Config/Services.php';
require_once APPPATH . 'Config/Services.php';

// Replaces the stand-in app's Config\Security before anything loads it
require_once SUPPORTPATH . 'Config/Security.php';

Services::autoloader()->initialize(new Autoload(), new Modules())->register();

if (is_file(COMPOSER_PATH)) {
    require_once COMPOSER_PATH;
}

// Bonfire's module namespaces must be known before any test runs
Namespaces::register();

require_once SYSTEMPATH . 'Config/DotEnv.php';
(new DotEnv(ROOTPATH))->load();

helper('url');

$routes = service('routes');
require_once APPPATH . 'Config/Routes.php';
$routes->getRoutes('*');
