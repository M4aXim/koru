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
 * Asks DNS about addresses and host names. Each question can take seconds when a name server is slow.
 */
class HostLookup
{
    /**
     * The host name that the address's owner gave it, or null. They can give any name: ask addressesOf() too.
     */
    public function nameOf(string $address): ?string
    {
        $host = gethostbyaddr($address);

        return $host === false || $host === $address ? null : strtolower($host);
    }

    /**
     * The IPv4 and IPv6 addresses of the host.
     *
     * @return list<string>
     */
    public function addressesOf(string $host): array
    {
        // It warns when the name server doesn't answer, which CodeIgniter would turn into an error page.
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        return array_map(static fn (array $record): string => $record['ip'] ?? $record['ipv6'], $records === false ? [] : $records);
    }
}
