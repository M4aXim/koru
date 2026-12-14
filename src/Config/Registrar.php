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

namespace Koru\Config;

class Registrar
{
    /**
     * Registers Koru as a Bonfire package module, so its Module.php is booted.
     */
    public static function Bonfire(): array
    {
        return ['packageModules' => ['Koru' => realpath(__DIR__ . '/..')]];
    }

    /**
     * Declares Koru's permissions and the groups that get them by default.
     * `php spark bonfire:permissions` applies the default grants.
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'koru.moderate'        => 'Can moderate forum topics and posts',
                'koru.manage'          => 'Can manage forums, tags and forum settings',
                'koru.bypass-throttle' => 'Is never rate-limited by the forum',
            ],
            'moduleGrants' => [
                'koru' => [
                    'superadmin' => ['koru.*'],
                    'admin'      => ['koru.moderate', 'koru.manage'],
                ],
            ],
        ];
    }
}
