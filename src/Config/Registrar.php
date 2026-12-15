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
     * Serves Koru's stylesheet from the package, as `asset_link('koru/css/koru.css', 'css')`.
     */
    public static function Assets(): array
    {
        return ['folders' => ['koru' => realpath(__DIR__ . '/../../resources')]];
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
                'koru.manage'          => 'Can manage forum settings',
                'koru.bypass-throttle' => 'Is never rate-limited by the forum',
                'koru.forums.list'     => 'Can see the forum tree in the admin',
                'koru.forums.create'   => 'Can add forums, categories and link forums',
                'koru.forums.edit'     => 'Can edit, reorder and nest forums',
                'koru.tags.list'       => 'Can see the tags in the admin',
                'koru.tags.create'     => 'Can add tags',
                'koru.tags.edit'       => 'Can edit tags',
                'koru.tags.delete'     => 'Can delete tags',
            ],
            'moduleGrants' => [
                'koru' => [
                    'superadmin' => ['koru.*'],
                    'admin'      => ['koru.moderate', 'koru.manage', 'koru.forums.*', 'koru.tags.*'],
                ],
            ],
        ];
    }
}
