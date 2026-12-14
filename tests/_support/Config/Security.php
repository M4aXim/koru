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

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Shield refuses cookie-based CSRF, so the test app uses session-based CSRF like a Bonfire install.
 */
class Security extends BaseConfig
{
    public string $csrfProtection = 'session';
    public bool $tokenRandomize   = false;
    public string $tokenName      = 'csrf_test_name';
    public string $headerName     = 'X-CSRF-TOKEN';
    public string $cookieName     = 'csrf_cookie_name';
    public int $expires           = 7200;
    public bool $regenerate       = true;
    public bool $redirect         = true;
}
