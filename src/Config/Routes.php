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

use CodeIgniter\Router\RouteCollection;
use Koru\Resources\ForumResource;

/** @var RouteCollection $routes */
$routes->group(trim(config('Koru')->routePrefix, '/'), ['namespace' => 'Koru\Controllers'], static function (RouteCollection $routes): void {
    $routes->get('/', 'HomeController::index', ['as' => 'koru-home']);
});

resource_routes($routes, ForumResource::class);
