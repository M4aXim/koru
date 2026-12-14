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
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Koru\Config\Koru;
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
     * Renders a Koru view. A theme overrides one by providing `koru/{name}.php`.
     */
    protected function view(string $name, array $data = []): string
    {
        $view = is_file(Theme::path($this->theme) . "koru/{$name}.php")
            ? "koru/{$name}"
            : "Koru\\Views\\{$name}";

        return $this->render($view, $data + [
            'layout'  => $this->config->layout,
            'section' => $this->config->section,
        ]);
    }
}
