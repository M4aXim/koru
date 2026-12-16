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
use CodeIgniter\Shield\Entities\User;

/**
 * Limits how many requests a minute a visitor makes, by `Config\Koru::$throttle`. Over the limit they get a 429 that
 * costs next to nothing. Guests are counted by network, bots that `Config\Koru::$bots` throttles by name, and members by
 * account, except those with the `koru.bypass-throttle` permission. Runs after GuestSession, as it asks who is signed in.
 *
 * A request that changes something counts as `write`, a `?before=` page as `expensive` and anything else as `read`.
 * A route says otherwise with its `throttle` option, such as `['throttle' => 'expensive']` for search.
 */
class TieredThrottle implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $user = auth()->loggedIn() ? auth()->user() : null;

        // Shield leaves someone banned signed in until they next need to sign in. They get what a guest gets.
        if ($user?->isBanned() === true) {
            $user = null;
        }

        if ($user?->can('koru.bypass-throttle') === true) {
            return null;
        }

        $class             = service('router')->getMatchedRouteOptions()['throttle'] ?? $this->routeClass($request);
        [$bucket, $limits] = $user === null ? $this->guestBudget($request) : ["user:{$user->id}", config('Koru')->throttle[$this->tier($user)]];
        $limit             = $limits[$class];
        $throttler         = service('throttler');

        // Hashed, as a cache key can't hold the colons of an IPv6 address.
        if ($throttler->check('koru_' . md5("{$bucket} {$class}"), $limit, MINUTE)) {
            return null;
        }

        service('throttleLog')->record($bucket, $class);

        $wait     = $throttler->getTokenTime();
        $response = service('response')
            ->setStatusCode(429)
            ->setHeader('Retry-After', (string) $wait)
            ->setContentType('text/plain')
            ->setBody(lang('Koru.throttled'));

        if ($request->hasHeader('HX-Request')) {
            // koru.js shows the toast. The page and its address stay as they are, with whatever the visitor wrote.
            $response
                ->setHeader('HX-Trigger', json_encode(['koru:toast' => ['message' => lang('Koru.slowDown', [$wait])]], JSON_THROW_ON_ERROR))
                ->setHeader('HX-Reswap', 'none')
                ->setHeader('HX-Push-Url', 'false');
        }

        return $response;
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

    /**
     * Whose budget a guest's request counts towards, and its limits by class: that of the network, or of a throttled
     * bot, which shares one as it can come from many networks at once.
     *
     * @return array{string, array{read: int, expensive: int, write: int}}
     */
    private function guestBudget(IncomingRequest $request): array
    {
        $bots   = service('botPolicy');
        $config = config('Koru');

        if ($bots->actionFor($request) === 'throttle') {
            // As long as the throttle log has room for.
            return [mb_substr("bot:{$bots->nameOf($request)}", 0, 50), $config->botLimits['throttle']];
        }

        return ['guest:' . $this->network($request->getIPAddress()), $config->throttle['guest']];
    }

    /**
     * @return 'member'|'staff'|'trusted'
     */
    private function tier(User $user): string
    {
        if ($user->can('koru.moderate')) {
            return 'staff';
        }

        $stats = db_connect()->table('koru_user_stats')->select('trust_level')->where('user_id', $user->id)->get()->getRow();

        return (int) ($stats->trust_level ?? 0) >= config('Koru')->trustedLevel ? 'trusted' : 'member';
    }

    /**
     * An IPv4 address, or the /64 network of an IPv6 one, as a single visitor can use every address in theirs.
     */
    private function network(string $address): string
    {
        $bytes = (string) inet_pton($address);

        // A server listening on IPv6 can see 203.0.113.7 as ::ffff:203.0.113.7, which would put all of IPv4 in one /64.
        if (str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")) {
            $bytes = substr($bytes, 12);
        }

        return strlen($bytes) === 4
            ? (string) inet_ntop($bytes)
            : inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
}
