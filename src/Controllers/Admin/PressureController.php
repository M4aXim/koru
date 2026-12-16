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

/**
 * Switches pressure mode on and off in the admin.
 */
class PressureController extends AdminController
{
    public function index(): RedirectResponse|string
    {
        if (! auth()->user()->can('koru.manage')) {
            return redirect()->to(ADMIN_AREA)->with('error', lang('Bonfire.notAuthorized'));
        }

        return $this->render('Koru\Views\admin\pressure', ['pressure' => service('pressureMode')]);
    }

    public function save(): RedirectResponse
    {
        if (! auth()->user()->can('koru.manage')) {
            return redirect()->to(ADMIN_AREA)->with('error', lang('Bonfire.notAuthorized'));
        }

        $pressure = service('pressureMode');

        if ($this->request->getPost('pressure') === 'on') {
            $pressure->switchOn();
        } else {
            $pressure->switchOff();
        }

        return redirect()->to(url_to('koru-pressure'))->with('message', $pressure->describe());
    }
}
