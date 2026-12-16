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

/**
 * Refuses the bots that `Config\Koru::$bots` blocks. Runs first, so that they cost no session and no query.
 */
class BlockedBots implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (service('botPolicy')->actionFor($request) !== 'block') {
            return null;
        }

        return service('response')->setStatusCode(403)->setContentType('text/plain')->setBody(lang('Koru.botBlocked'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
