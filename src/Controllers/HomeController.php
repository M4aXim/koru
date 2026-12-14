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

use Koru\Models\ForumModel;

class HomeController extends BaseController
{
    /**
     * The feed of recent discussions, or the category index, as `Config\Koru::$home` says.
     */
    public function index(): string
    {
        $data = ['forums' => model(ForumModel::class)->tree()];

        return $this->config->home === 'index'
            ? $this->view('index', $data)
            : $this->view('home', $data);
    }
}
