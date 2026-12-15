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

namespace Koru\Resources;

use Bonfire\Resources\Actions\DeleteRecords;
use Bonfire\Resources\Fields\Text;
use Bonfire\Resources\Resource;
use Koru\Models\TagModel;

/**
 * The admin's tags.
 */
class TagResource extends Resource
{
    public string $model      = TagModel::class;
    public string $slug       = 'tags';
    public string $permission = 'koru.tags';
    public array $pages       = ['list', 'create', 'edit'];
    public array $search      = ['name', 'slug'];

    public function title(): string
    {
        return lang('Koru.tags');
    }

    public function fields(): array
    {
        return [
            Text::make('name')->label(lang('Koru.name')),
            Text::make('slug')->label(lang('Koru.slug'))->instructions(lang('Koru.tagSlugHint')),
            Text::make('color')->label(lang('Koru.color'))->instructions(lang('Koru.colorHint')),
        ];
    }

    /**
     * A slug left empty is made from the name, before the model checks it. A name with no letters or digits to make
     * one from leaves it empty, which the model refuses.
     */
    public function beforeSave(array $data, mixed $record): array
    {
        if ((string) $data['slug'] === '') {
            helper('url');
            $slug         = mb_url_title(str_replace('_', ' ', (string) $data['name']), '-', true);
            $data['slug'] = trim(substr($slug, 0, 30), '-');
        }

        if ($data['color'] === '') {
            $data['color'] = null;
        }

        return $data;
    }

    public function actions(): array
    {
        return [new DeleteRecords($this)];
    }
}
