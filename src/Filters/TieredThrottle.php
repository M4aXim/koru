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
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Limits how many requests a minute a visitor makes, by `Config\Koru::$throttle`. Over the limit they get a 429 that
 * costs next to nothing. Runs after GuestSession, as it asks who is signed in.
 *
 * A request that changes something counts as `write`, a `?before=` page as `expensive` and anything else as `read`.
 * A route says otherwise with an argument, such as `TieredThrottle::class . ':expensive'` for search.
 */
class TieredThrottle implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $class     = $arguments[0] ?? $this->routeClass($request);
        $bucket    = 'guest:' . $request->getIPAddress();
        $throttler = service('throttler');

        // Hashed, as a cache key can't hold the colons of an IPv6 address.
        if ($throttler->check('koru_' . md5("{$bucket} {$class}"), config('Koru')->throttle['guest'][$class], MINUTE)) {
            return null;
        }

        return service('response')
            ->setStatusCode(429)
            ->setHeader('Retry-After', (string) $throttler->getTokenTime())
            ->setContentType('text/plain')
            ->setBody(lang('Koru.throttled'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /**
     * @return 'expensive'|'read'|'write'
     */
    private function routeClass(IncomingRequest $request): string
    {
        return match (true) {
            ! $request->is('get') && ! $request->is('head') => 'write',
            $request->getGet('before') !== null             => 'expensive',
            default                                         => 'read',
        };
    }
}
