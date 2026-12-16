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

namespace Koru;

use CodeIgniter\Session\Session;
use Config\Services;
use Koru\Filters\GuestCache;

/**
 * A session for a visitor who has none yet. Reading it finds nothing and sends no cookie. The first write, such as a
 * remember-me sign-in or a form's CSRF token, starts the site's real session.
 */
class LazySession extends Session
{
    public function start()
    {
        $this->startOnce();

        return $this;
    }

    public function destroy(): void
    {
        if (isset($_SESSION)) {
            parent::destroy();
        }
    }

    public function set($data, $value = null): void
    {
        $this->startOnce();

        parent::set($data, $value);
    }

    public function __set(string $key, $value): void
    {
        $this->set($key, $value);
    }

    public function regenerate(bool $destroy = false): void
    {
        $this->startOnce();

        parent::regenerate($destroy);
    }

    /**
     * CodeIgniter creates $_SESSION when flash or temporary data is read, and takes that for a started session.
     */
    public function getFlashdata(?string $key = null)
    {
        return isset($_SESSION) ? parent::getFlashdata($key) : $this->get($key);
    }

    public function getTempdata(?string $key = null)
    {
        return isset($_SESSION) ? parent::getTempdata($key) : $this->get($key);
    }

    /**
     * Has CodeIgniter build and start the session the site is configured for. This object then works on it, because both
     * keep their data in $_SESSION.
     */
    private function startOnce(): void
    {
        if (! isset($_SESSION)) {
            Services::session(null, false);
            // A filter can start it after GuestCache let everyone keep the page, which now sends this visitor's cookie.
            GuestCache::keepPrivate(service('response'));
        }
    }
}
