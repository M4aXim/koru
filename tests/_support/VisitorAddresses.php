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

namespace Tests\Support;

/**
 * Sends requests from different addresses.
 */
trait VisitorAddresses
{
    protected function tearDownVisitorAddresses(): void
    {
        service('request')->setGlobal('server', array_diff_key($_SERVER, ['REMOTE_ADDR' => '']));
    }

    private function from(string $address): self
    {
        service('request')->setGlobal('server', ['REMOTE_ADDR' => $address, 'REQUEST_TIME_FLOAT' => microtime(true)] + $_SERVER);

        return $this;
    }
}
