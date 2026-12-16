<?php

declare(strict_types=1);

/**
 * This file is part of Koru.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Koru\Policies;

use CodeIgniter\HTTP\RequestInterface;

/**
 * What `Config\Koru::$bots` says to do with a request, by the user agent it claims.
 */
class BotPolicy
{
    /**
     * The first bot in `$bots` that the user agent names, or null.
     */
    public function nameOf(RequestInterface $request): ?string
    {
        $agent = $request->getHeaderLine('User-Agent');

        return array_find(array_keys(config('Koru')->bots), static fn (string $name): bool => stripos($agent, $name) !== false);
    }

    /**
     * @return 'allow'|'block'|'throttle'
     */
    public function actionFor(RequestInterface $request): string
    {
        $name = $this->nameOf($request);

        return $name === null ? 'allow' : config('Koru')->bots[$name];
    }
}
