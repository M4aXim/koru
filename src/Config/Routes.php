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
use Koru\Filters\BlockedBots;
use Koru\Filters\GuestSession;
use Koru\Filters\TieredThrottle;
use Koru\Resources\ForumResource;
use Koru\Resources\TagResource;

/** @var RouteCollection $routes */
$routes->group(trim(config('Koru')->routePrefix, '/'), ['namespace' => 'Koru\Controllers', 'filter' => [BlockedBots::class, GuestSession::class, TieredThrottle::class]], static function (RouteCollection $routes): void {
    $routes->get('/', 'HomeController::index', ['as' => 'koru-home']);
    // Each address starts with the ID, as in `f/12-plugins`, so a changed slug never breaks a link.
    $routes->get('f/(:segment)', 'ForumsController::show/$1', ['as' => 'koru-forum']);
    $routes->get('t/(:segment)', 'TopicsController::show/$1', ['as' => 'koru-topic']);
    $routes->get('t/(:segment)/(:num)', 'TopicsController::show/$1/$2', ['as' => 'koru-topic-page']);
    $routes->get('p/(:num)', 'PostsController::show/$1', ['as' => 'koru-post']);
    $routes->get('tag/(:segment)', 'TagsController::show/$1', ['as' => 'koru-tag']);
    $routes->get('sitemap.xml', 'CrawlersController::sitemap', ['as' => 'koru-sitemap']);
    // At most nine digits, as no database has an ID for more.
    $routes->get('sitemap-([1-9][0-9]{0,8}).xml', 'CrawlersController::sitemapPage/$1', ['as' => 'koru-sitemap-page']);
});

// Outside the group: crawlers look for it at the site's root, and one that gets an error may stop crawling or ignore it.
$routes->get('robots.txt', '\Koru\Controllers\CrawlersController::robots', ['filter' => GuestSession::class]);

resource_routes($routes, ForumResource::class);
resource_routes($routes, TagResource::class);

$routes->group(ADMIN_AREA, ['namespace' => 'Koru\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('forums/(:num)/access', 'ForumAccessController::edit/$1', ['as' => 'forums-access']);
    $routes->post('forums/(:num)/access', 'ForumAccessController::save/$1');
});
