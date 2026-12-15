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
