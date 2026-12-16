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

namespace Tests\Support;

use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Starts each request without a session, as a web server does. The test case puts a started one in place, and a visitor
 * with one isn't the guest whose pages are cached.
 */
trait FreshVisitors
{
    /**
     * @var array<string, string> what the visitor's browser sends
     */
    private array $cookies = [];

    /**
     * Off, requests keep the session, and with it the user of actingAs().
     */
    private bool $startsFresh = true;

    private Closure $startFresh;

    protected function setUpFreshVisitors(): void
    {
        $this->startFresh = function (): void {
            if (! $this->startsFresh) {
                return;
            }

            unset($_SESSION);
            service('request')->setGlobal('cookie', $this->cookies);
            Services::resetSingle('session');
            Services::resetSingle('auth');
            Services::resetSingle('security');
        };
        // Keeps the cookies of the last test.
        Services::resetSingle('response');
        Events::on('pre_system', $this->startFresh);
    }

    protected function tearDownFreshVisitors(): void
    {
        Events::removeListener('pre_system', $this->startFresh);
        service('request')->setGlobal('cookie', []);
    }

    /**
     * A page's response of its own, which the next request leaves alone.
     *
     * @param array<string, string> $headers
     */
    protected function visit(string $path, array $headers = []): ResponseInterface
    {
        Services::resetSingle('response');
        // Holds the last page's links and styles.
        Services::resetSingle('viewMeta');

        try {
            return $this->withHeaders($headers)->get($path)->response();
        } catch (PageNotFoundException) {
            // Under test, CodeIgniter throws it on instead of showing its error page.
            return service('response')->setStatusCode(404)->setBody('');
        }
    }
}
