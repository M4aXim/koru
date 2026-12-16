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
use CodeIgniter\I18n\Time;
use Config\App;
use Config\ContentSecurityPolicy;
use Koru\CachedPage;
use Koru\PageVersion;
use Koru\PageVersions;
use Koru\Refusal;

/**
 * Keeps the pages guests get in the app's cache, and lets browsers and proxies keep them too. Under pressure, guests get
 * nothing else. Runs last, after GuestSession and TieredThrottle.
 *
 * A route whose pages can be cached has the option `cached`, such as `lists tab before`: the PageVersions scope they
 * depend on, `lists` or `topic`, and then the query parameters that change what they show. Each parameter's value is a
 * number or a lowercase word.
 */
class GuestCache implements FilterInterface
{
    private const string SHARED = 'public, max-age=0, s-maxage=60, stale-while-revalidate=300';

    /**
     * Seconds after which a page is built again though its content hasn't changed, for what else the site puts on it.
     */
    private const int FRESH = HOUR;

    /**
     * Seconds a page is kept at all.
     */
    private const int KEPT = DAY;

    /**
     * Seconds the others get the old page while one request builds the new one, should it never finish.
     */
    private const int BUILDING = 10;

    /**
     * Seconds the old page is shown for in all, when no request manages to build the new one.
     */
    private const int OUTDATED = 300;

    /**
     * Whether this request's response says that everyone may keep it.
     */
    private static bool $isShared = false;

    /**
     * The address's key in the cache, or null when its page can't be cached.
     */
    private ?string $key = null;

    /**
     * Whether the page may be stored, and not only read. Not with parameters it doesn't know: a theme might print them,
     * and a scraper could fill the cache.
     */
    private bool $storable = false;

    /**
     * The page's version, read before the page is built: a write in the meantime makes it outdated at once.
     */
    private PageVersion $version;

    /**
     * When the version was read.
     */
    private int $startedAt;

    /**
     * The page this response shows, when others may see it too.
     */
    private ?CachedPage $shown = null;

    public function before(RequestInterface $request, $arguments = null)
    {
        // Someone banned is still signed in, but gets no more than a guest.
        if (! $request instanceof IncomingRequest || (auth()->loggedIn() && ! auth()->user()->isBanned())) {
            return null;
        }

        $pressure = service('pressureMode')->isOn();

        // A session may hold a message for this visitor, so they get a page of their own. Not under pressure, as anyone
        // can send a session's cookie.
        if (isset($_SESSION) && ! $pressure) {
            return null;
        }

        if ($pressure && TieredThrottle::routeClass($request) !== 'read') {
            return $this->turnAway($request);
        }

        $this->identify($request);

        if ($this->key === null) {
            return $pressure ? $this->turnAway($request) : null;
        }

        // Looked for inside the header, as it can list several, and Apache adds `-gzip` to the tag.
        if (! isset($_SESSION) && str_contains($request->getHeaderLine('If-None-Match'), $this->tag($this->version))) {
            return $this->share(service('response')->setStatusCode(304), $this->version);
        }

        $page = service('cache')->get($this->key);

        if (! $page instanceof CachedPage || $page->version->withdrawn !== $this->version->withdrawn) {
            return $pressure ? $this->turnAway($request) : null;
        }

        $current = $page->version->current === $this->version->current && $page->builtAt > $this->startedAt - self::FRESH;

        // A request that can't store the page doesn't keep others from building it.
        return $current || $pressure || ($this->storable && ! $this->startBuilding()) ? $this->show($request, $page) : null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($this->shown === null && $request instanceof IncomingRequest) {
            service('pressureMode')->recordPage(microtime(true) - (float) $request->getServer('REQUEST_TIME_FLOAT'));
        }

        // Building the page may have started a session, and put what that holds on it.
        if (auth()->loggedIn() || self::isPersonal($response)) {
            return self::keepPrivate($response);
        }

        if ($this->shown === null) {
            if ($this->key === null || $response->getStatusCode() !== 200) {
                return self::keepPrivate($response);
            }

            $this->shown = new CachedPage((string) $response->getBody(), $response->getHeaderLine('Content-Type'), $this->version, $this->startedAt);
            $this->store($this->shown);
        }

        if (self::hasNonce((string) $response->getBody())) {
            return self::keepPrivate($response);
        }

        $changedAt = $this->shown->version->changedAt;

        // The page may miss a change made later in the second it was built in, which would have the same date.
        if ($changedAt < $this->shown->builtAt) {
            $date = gmdate('D, d M Y H:i:s', $changedAt) . ' GMT';
            $response->setHeader('Last-Modified', $date);

            // Only this date, as any other may be when the client got an older copy.
            if (! $request->hasHeader('If-None-Match') && $request->getHeaderLine('If-Modified-Since') === $date) {
                $response->setStatusCode(304)->setBody('');
            }
        }

        return $this->share($response, $this->shown->version);
    }

    /**
     * Takes back that everyone may keep the response, when a filter that ran after this one put a cookie or a nonce on
     * it. Runs when the response is done.
     */
    public static function check(): void
    {
        $response = service('response');

        if (self::$isShared && (self::isPersonal($response) || self::hasNonce((string) $response->getBody()))) {
            self::keepPrivate($response);
        }

        self::$isShared = false;
    }

    private static function isPersonal(ResponseInterface $response): bool
    {
        return isset($_SESSION) || $response->getCookies() !== [];
    }

    /**
     * Whether the page has a nonce of the site's content security policy, or a place for one. It works for one response
     * only.
     */
    private static function hasNonce(string $body): bool
    {
        $policy = config(ContentSecurityPolicy::class);

        return str_contains($body, 'nonce="')
            || (config(App::class)->CSPEnabled && (str_contains($body, $policy->scriptNonceTag) || str_contains($body, $policy->styleNonceTag)));
    }

    /**
     * Keeps a response out of every cache.
     */
    public static function keepPrivate(ResponseInterface $response): ResponseInterface
    {
        // Setting a header adds to CodeIgniter's default one.
        return $response
            ->removeHeader('ETag')
            ->removeHeader('Last-Modified')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'private, no-store');
    }

    /**
     * Refuses a guest under pressure, or has the site's own challenge decide. Null lets them in.
     */
    private function turnAway(IncomingRequest $request): ?ResponseInterface
    {
        $challenge = config('Koru')->challenge;

        if ($challenge !== null) {
            $response = (new $challenge())->challenge($request);

            return $response === null ? null : self::keepPrivate($response);
        }

        $left = service('pressureMode')->secondsLeft();

        return self::keepPrivate(Refusal::response($request, 503, lang('Koru.underPressure', [url_to('login')]), lang('Koru.busy')))
            ->setHeader('Retry-After', (string) ($left > 0 ? $left : config('Koru')->pressureLimits['coolDown']));
    }

    /**
     * Lets browsers and proxies keep a response, and ask whether it's still current.
     */
    private function share(ResponseInterface $response, PageVersion $version): ResponseInterface
    {
        self::$isShared = true;

        return $response
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', self::SHARED)
            // Signing in adds a cookie, and the member must not get the guest's copy.
            ->setHeader('Vary', config(App::class)->negotiateLocale ? 'Cookie, Accept-Language' : 'Cookie')
            ->setHeader('ETag', 'W/"' . $this->tag($version) . '"');
    }

    /**
     * Answers with a cached page. The filters that run after a page is built run on it too, as Bonfire's put alerts and
     * the consent banner on it. CodeIgniter skips them when a filter answers.
     */
    private function show(IncomingRequest $request, CachedPage $page): ResponseInterface
    {
        $this->shown = $page;

        $response = service('response')->setBody($page->body)->setHeader('Content-Type', $page->type);
        $filters  = service('filters');
        $filters->setResponse($response);
        $filtered = $filters->run($request->getPath(), 'after');

        return $filtered instanceof ResponseInterface ? $filtered : $response;
    }

    private function store(CachedPage $page): void
    {
        // A place for a nonce may be stored, as CodeIgniter fills it in for each response, but not a nonce.
        if ($this->storable && ! str_contains($page->body, 'nonce="')) {
            service('cache')->save($this->key, $page, self::KEPT);
            service('cache')->delete("{$this->key}_building");
        }
    }

    /**
     * Whether this request is the one to build the page again, while others get the old one. Caches have no lock that
     * works on all of them, so now and then two requests that arrive at the same moment both build it. When one after
     * the other fails for a while, as for a page that is now a 404, every request tries.
     */
    private function startBuilding(): bool
    {
        $key              = "{$this->key}_building";
        $now              = $this->startedAt;
        [$first, $latest] = service('cache')->get($key) ?? [$now, 0];

        // Long ago, so not one of the same series.
        if ($latest <= $now - 2 * self::BUILDING) {
            $first = $now;
        }

        if ($latest > $now - self::BUILDING && $first > $now - self::OUTDATED) {
            return false;
        }

        service('cache')->save($key, [$first, $now], 2 * self::BUILDING);

        return true;
    }

    private function tag(PageVersion $version): string
    {
        return md5("{$this->key} {$version->current}");
    }

    /**
     * Sets the page's key and version, when it can be cached.
     */
    private function identify(IncomingRequest $request): void
    {
        $option = service('router')->getMatchedRouteOptions()['cached'] ?? null;

        if ($option === null || ! $request->is('get')) {
            return;
        }

        $parameters = explode(' ', (string) $option);
        $scope      = array_shift($parameters);
        $given      = (array) $request->getGet();
        $known      = [];

        foreach (array_intersect($parameters, array_keys($given)) as $name) {
            // Only one spelling of each value.
            if (! is_string($given[$name]) || preg_match('/\A(?:[1-9]\d{0,9}|[a-z]+)\z/', $given[$name]) !== 1) {
                return;
            }

            $known[$name] = $given[$name];
        }

        // After a cursor, the page number changes nothing.
        if (isset($known['before'])) {
            unset($known['page']);
        }

        $this->storable  = $given === $known;
        $this->startedAt = Time::now()->getTimestamp();
        $this->version   = service('pageVersions')->of($scope === 'topic' ? PageVersions::topic((int) service('router')->params()[0]) : PageVersions::LISTS);
        $this->key       = 'koru_page_' . md5(implode(' ', [$request->getLocale(), current_url(), http_build_query($known)]));
    }
}
