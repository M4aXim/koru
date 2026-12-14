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

namespace Koru\Validation;

use Koru\Models\ForumModel;

/**
 * Rules for the forum form. Bonfire's form validates its values under `fields`.
 */
class ForumRules
{
    /**
     * The parent must be a category or forum that exists, and not the forum itself or one under it,
     * which would cut the forum out of the tree.
     *
     * @param string|null $id the ID of the forum being edited, or empty for a new one
     */
    public function koru_forum_parent(?string $value, ?string $id, array $data, ?string &$error = null): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        $id = (string) $id;

        $parent = model(ForumModel::class)->find($value);

        if ($parent === null || $parent->isLink()) {
            $error = lang('Koru.parentInvalid');

            return false;
        }

        if ($id !== '' && ((string) $parent->id === $id || str_contains((string) $parent->path, "/{$id}/"))) {
            $error = lang('Koru.parentIsDescendant');

            return false;
        }

        return true;
    }

    /**
     * A link forum needs an http or https address to link to.
     *
     * @param string $typeField the dotted name of the field that holds the forum's type, such as `fields.type`
     */
    public function koru_link_url(?string $value, string $typeField, array $data, ?string &$error = null): bool
    {
        if (dot_array_search($typeField, $data) !== 'link') {
            return true;
        }

        $scheme = strtolower((string) parse_url((string) $value, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            $error = lang('Koru.linkUrlRequired');

            return false;
        }

        return true;
    }
}
