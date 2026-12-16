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

use Bonfire\Core\BaseController as BonfireController;
use Bonfire\View\Theme;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Koru\Config\Koru;
use Koru\Refusal;
use Psr\Log\LoggerInterface;

/**
 * Renders Koru's public pages inside the site theme.
 */
abstract class BaseController extends BonfireController
{
    protected Koru $config;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->config = config('Koru');
        $this->theme  = $this->config->theme;
    }

    /**
     * Renders a Koru view. A theme overrides one by providing `koru/{name}.php`, and the forum's shell
     * by providing `koru/layout.php`. Pages extend `$shell`, which extends the site's `$layout`, and include
     * `$topicList`, `$tagList`, `$postForm` and `$pager`. The shell's navigation lists `$categories`, the top-level categories, unless the page already passes them.
     *
     * @param string $canonical the address search engines should list the page under. A page after a `?before=` cursor
     *                          or with a filter has that of the whole list.
     */
    protected function view(string $name, string $canonical, array $data = []): string
    {
        service('viewMeta')->addLink(['rel' => 'canonical', 'href' => $canonical]);

        $data['categories'] ??= model('ForumModel')->categories();

        return $this->render($this->locate($name), $data + [
            'shell'     => $this->locate('layout'),
            'pager'     => $this->locate('pager'),
            'topicList' => $this->locate('topics'),
            'tagList'   => $this->locate('tags'),
            'postForm'  => $this->locate('post_form'),
            'layout'    => $this->config->layout,
            'section'   => $this->config->section,
        ]);
    }

    /**
     * A permanent redirect to `$url`, keeping the query string, when the request used another spelling of the
     * address, such as an old slug. Null when it already used `$url`.
     */
    protected function redirectToCanonical(string $url): ?RedirectResponse
    {
        if (current_url() === $url) {
            return null;
        }

        $query = http_build_query((array) $this->request->getGet());

        return redirect()->to($query === '' ? $url : "{$url}?{$query}", 301);
    }

    /**
     * Sends a guest to the sign-in page, and from there back to the page they asked for. With htmx, only says so: a member
     * whose session ended keeps what they wrote.
     */
    protected function signIn(): ResponseInterface
    {
        if ($this->request->hasHeader('HX-Request')) {
            return Refusal::response($this->request, 401, lang('Koru.signInText'), lang('Koru.signedOut'));
        }

        if ($this->request->is('get')) {
            // As Shield's own filters do.
            session()->setTempdata('beforeLoginUrl', current_url(), 300);
        }

        return redirect()->to(url_to('login'));
    }

    /**
     * Sends the visitor to the page that shows what their form saved. htmx follows a redirect by itself, and would swap
     * the page into the form, so it's told to have the browser go there.
     */
    protected function saved(string $url): ResponseInterface
    {
        return $this->request->hasHeader('HX-Request')
            ? $this->response->setHeader('HX-Redirect', $url)
            : redirect()->to($url, 303);
    }

    /**
     * The theme's `koru/{name}` view if it has one, otherwise Koru's own.
     */
    private function locate(string $name): string
    {
        return is_file(Theme::path($this->theme) . "koru/{$name}.php")
            ? "koru/{$name}"
            : "Koru\\Views\\{$name}";
    }
}
