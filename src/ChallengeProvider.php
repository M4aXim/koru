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

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Tells people from scrapers, such as with a proof of work, while the forum is under pressure. Name your class in
 * `Config\Koru::$challenge`. It's made without constructor arguments.
 */
interface ChallengeProvider
{
    /**
     * Asked for each request that a guest would otherwise get a 503 for. Cached pages are shown without a challenge.
     *
     * @return ResponseInterface|null the challenge to show, or null for a guest who has passed it, who then gets the page
     */
    public function challenge(IncomingRequest $request): ?ResponseInterface;
}
