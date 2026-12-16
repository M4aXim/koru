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

namespace Koru\Policies;

use CodeIgniter\Cache\CacheInterface;
use CodeIgniter\HTTP\RequestInterface;
use Koru\HostLookup;
use Koru\IpAddress;

/**
 * What `Config\Koru::$bots` says to do with a request, by the user agent it claims, and whether that claim is true.
 */
class BotPolicy
{
    /**
     * The domain that each search engine names its crawlers' addresses in. Google's `googleusercontent.com` isn't here,
     * as anyone can rent a server in it.
     */
    private const array CRAWLER_DOMAINS = ['googlebot' => 'googlebot.com', 'bingbot' => 'search.msn.com'];

    public function __construct(private readonly CacheInterface $cache, private readonly HostLookup $dns)
    {
    }

    /**
     * Whether the request claims to be a search engine's crawler and comes from one of its addresses: the address's
     * host name is in the engine's domain, and that host has the address. DNS's answer is cached by network. Never for a
     * bot that `$bots` doesn't allow, or with `$verifySearchEngines` off.
     */
    public function isVerified(RequestInterface $request): bool
    {
        if (! config('Koru')->verifySearchEngines || $this->actionFor($request) !== 'allow') {
            return false;
        }

        $agent  = strtolower($request->getHeaderLine('User-Agent'));
        $domain = array_find(self::CRAWLER_DOMAINS, static fn (string $domain, string $engine): bool => str_contains($agent, $engine));

        if ($domain === null) {
            return false;
        }

        $address = IpAddress::plain($request->getIPAddress());
        $key     = 'koru_crawler_' . md5("{$domain} " . IpAddress::network($address));
        $known   = $this->cache->get($key);

        if (is_bool($known)) {
            return $known;
        }

        // Until DNS answers, the network's other requests don't ask too. Many at once would all wait for it.
        $this->cache->save($key, false, MINUTE);

        $host   = $this->dns->nameOf($address);
        $proven = $host !== null && str_ends_with($host, ".{$domain}") && in_array($address, array_map(IpAddress::plain(...), $this->dns->addressesOf($host)), true);
        // A no may only be a name server that didn't answer, so it's soon asked again.
        $this->cache->save($key, $proven, $proven ? DAY : 5 * MINUTE);

        return $proven;
    }

    /**
     * The first bot in `$bots` that the user agent names, or null.
     */
    public function nameOf(RequestInterface $request): ?string
    {
        $agent = strtolower($request->getHeaderLine('User-Agent'));

        return array_find(array_keys(config('Koru')->bots), static fn (string $name): bool => str_contains($agent, strtolower($name)));
    }

    /**
     * @return 'allow'|'block'|'throttle'
     */
    public function actionFor(RequestInterface $request): string
    {
        $name = $this->nameOf($request);

        return $name === null ? 'allow' : config('Koru')->bots[$name];
    }
}
