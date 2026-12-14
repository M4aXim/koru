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

namespace Koru\Controllers\Admin;

use Bonfire\Core\AdminController;
use CodeIgniter\HTTP\RedirectResponse;

class ForumController extends AdminController
{
    public function index(): RedirectResponse|string
    {
        if (! auth()->user()->can('koru.manage')) {
            return redirect()->to(ADMIN_AREA)->with('error', lang('Bonfire.notAuthorized'));
        }

        return $this->render('Koru\Views\admin\index');
    }
}
