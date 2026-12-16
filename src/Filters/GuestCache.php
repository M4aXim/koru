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
use Koru\PageVersion;
use Koru\PageVersions;

/**
 * Keeps the pages guests get in the app's cache, and lets browsers and proxies keep them too. Runs last, after
 * GuestSession and TieredThrottle.
 *
 * A route whose pages can be cached has the option `cached`: the PageVersions scope they depend on, `lists` or `topic`,
 * and then the query parameters that change what they show. Each parameter's value is a number or a lowercase word.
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
    private ?PageVersion $version = null;

    /**
     * The cached page this response shows.
     *
     * @var array{body: string, type: string, version: PageVersion, builtAt: int}|null
     */
    private ?array $shown = null;

    public function before(RequestInterface $request, $arguments = null)
    {
        // A session may hold a message for this visitor, which belongs on no one else's page.
        if (! $request instanceof IncomingRequest || auth()->loggedIn() || isset($_SESSION)) {
            return null;
        }

        $this->identify($request);

        if ($this->key === null) {
            return null;
        }

        $page = service('cache')->get($this->key);

        if (is_array($page) && $page['version']->current === $this->version->current && $page['builtAt'] > Time::now()->getTimestamp() - self::FRESH) {
            return $this->show($request, $page);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($this->shown === null && $this->key !== null && $response->getStatusCode() === 200) {
            $this->shown = [
                'body'    => (string) $response->getBody(),
                'type'    => $response->getHeaderLine('Content-Type'),
                'version' => $this->version,
                'builtAt' => Time::now()->getTimestamp(),
            ];

            if ($this->storable) {
                service('cache')->save($this->key, $this->shown, self::KEPT);
            }
        }

        if ($this->shown === null) {
            return self::keepPrivate($response);
        }

        return $this->share($response, $this->shown['version']);
    }

    /**
     * Keeps a response out of every cache.
     */
    public static function keepPrivate(ResponseInterface $response): ResponseInterface
    {
        // Setting a header adds to CodeIgniter's default one.
        return $response->removeHeader('Cache-Control')->setHeader('Cache-Control', 'private, no-store');
    }

    /**
     * Lets browsers and proxies keep a response, and ask whether it's still current.
     */
    private function share(ResponseInterface $response, PageVersion $version): ResponseInterface
    {
        return $response
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', self::SHARED)
            // Signing in adds a cookie, and the member must not get the guest's copy.
            ->setHeader('Vary', 'Cookie')
            ->setHeader('ETag', 'W/"' . $this->tag($version) . '"')
            ->setHeader('Last-Modified', gmdate('D, d M Y H:i:s', $version->changedAt) . ' GMT');
    }

    /**
     * Answers with a cached page. The filters that run after a page is built run on it too, as Bonfire's put alerts and
     * the consent banner on it. CodeIgniter skips them when a filter answers.
     *
     * @param array{body: string, type: string, version: PageVersion, builtAt: int} $page
     */
    private function show(IncomingRequest $request, array $page): ResponseInterface
    {
        $this->shown = $page;

        $response = service('response')->setBody($page['body'])->setHeader('Content-Type', $page['type']);
        $filters  = service('filters');
        $filters->setResponse($response);
        $filters->run($request->getPath(), 'after');

        return $response;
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
        $cached = service('router')->getMatchedRouteOptions()['cached'] ?? null;

        if ($cached === null || ! $request->is('get')) {
            return;
        }

        $scope = array_shift($cached);
        $given = (array) $request->getGet();
        $known = [];

        foreach ($cached as $name) {
            $value = $given[$name] ?? null;

            if ($value === null) {
                continue;
            }

            // Only one spelling of each value.
            if (! is_string($value) || preg_match('/\A(?:[1-9]\d{0,9}|[a-z]+)\z/', $value) !== 1) {
                return;
            }

            $known[$name] = $value;
        }

        // After a cursor, the page number changes nothing.
        if (isset($known['before'])) {
            unset($known['page']);
        }

        $this->storable = $given === $known;
        $this->version  = service('pageVersions')->of($scope === 'topic' ? PageVersions::topic((int) service('router')->params()[0]) : PageVersions::LISTS);
        $this->key      = 'koru_page_' . md5(implode(' ', [$request->getLocale(), current_url(), http_build_query($known)]));
    }
}
