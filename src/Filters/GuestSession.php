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

namespace Koru\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Session\Handlers\ArrayHandler;
use Config\Services;
use Config\Session;
use Koru\LazySession;

/**
 * Keeps a guest's page free of cookies, so it can be cached. Shield's `auth()` and Bonfire's alerts read the session on
 * every page, and CodeIgniter starts one, with its cookie, as soon as anything asks for it.
 */
class GuestSession implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $config = config(Session::class);

        // Someone with a session keeps it, and so does a request that something has started one for already. A worker may
        // also still hold the last visitor's $_SESSION: starting a real session clears it, a lazy one would read it.
        if (isset($_SESSION) || service('request')->getCookie($config->cookieName) !== null) {
            return null;
        }

        Services::override('session', new LazySession(new ArrayHandler($config, $request->getIPAddress()), $config));

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
