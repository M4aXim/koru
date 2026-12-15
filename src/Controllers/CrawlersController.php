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

namespace Koru\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Koru\Sitemap;

/**
 * The files for crawlers rather than people.
 */
class CrawlersController extends Controller
{
    /**
     * Keeps crawlers out of the pages that only show other pages' topics and posts again, and the blocked ones out of
     * the whole forum.
     */
    public function robots(): ResponseInterface
    {
        $forum   = rtrim((string) parse_url(url_to('koru-home'), PHP_URL_PATH), '/');
        $blocked = array_keys(config('Koru')->bots, 'block', true);
        $groups  = [];

        if ($blocked !== []) {
            $groups[] = [...array_map(static fn (string $bot): string => "User-agent: {$bot}", $blocked), 'Disallow: ' . ($forum === '' ? '/' : $forum)];
        }

        $groups[] = [
            'User-agent: *',
            "Disallow: {$forum}/search",
            "Disallow: {$forum}/p/",
            ...array_map(static fn (string $variant): string => "Disallow: {$forum}*?*{$variant}=", ['before', 'sort', 'tab']),
        ];
        $groups[] = ['Sitemap: ' . url_to('koru-sitemap')];

        return $this->response
            ->setContentType('text/plain')
            ->setBody(implode("\n\n", array_map(static fn (array $lines): string => implode("\n", $lines), $groups)) . "\n");
    }

    public function sitemap(): ResponseInterface
    {
        return $this->xml((new Sitemap(service('cache')))->index());
    }

    public function sitemapPage(string $page): ResponseInterface
    {
        return $this->xml((new Sitemap(service('cache')))->page((int) $page));
    }

    private function xml(?string $xml): ResponseInterface
    {
        if ($xml === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setContentType('application/xml')->setBody($xml);
    }
}
