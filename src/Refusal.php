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
 * Turns a request away for now, at next to no cost. Say when to try again with a `Retry-After` header.
 */
final class Refusal
{
    /**
     * @param string $message the page
     * @param string $toast   what htmx shows instead
     */
    public static function response(IncomingRequest $request, int $status, string $message, string $toast): ResponseInterface
    {
        $response = service('response')
            ->setStatusCode($status)
            ->setContentType('text/plain')
            ->setBody($message);

        if ($request->hasHeader('HX-Request')) {
            // koru.js shows the toast. The page and its address stay as they are, with whatever the visitor wrote.
            $response
                ->setHeader('HX-Trigger', json_encode(['koru:toast' => ['message' => $toast]], JSON_THROW_ON_ERROR))
                ->setHeader('HX-Reswap', 'none')
                ->setHeader('HX-Push-Url', 'false');
        }

        return $response;
    }
}
