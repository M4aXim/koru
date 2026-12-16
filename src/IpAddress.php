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

/**
 * Reads visitors' addresses.
 */
final class IpAddress
{
    /**
     * The address in its shortest spelling, with one that a server listening on IPv6 sees as ::ffff:203.0.113.7 as
     * 203.0.113.7.
     */
    public static function plain(string $address): string
    {
        $bytes = (string) inet_pton($address);

        return (string) inet_ntop(str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff") ? substr($bytes, 12) : $bytes);
    }

    /**
     * An IPv4 address, or the /64 network of an IPv6 one, as a single visitor can use every address in theirs. Some
     * providers give each customer as much as a /48.
     *
     * @param 48|64 $prefix
     */
    public static function network(string $address, int $prefix = 64): string
    {
        // Mapped addresses would put all of IPv4 in one /64.
        $address = self::plain($address);

        return str_contains($address, ':')
            ? inet_ntop(str_pad(substr((string) inet_pton($address), 0, intdiv($prefix, 8)), 16, "\0")) . "/{$prefix}"
            : $address;
    }
}
