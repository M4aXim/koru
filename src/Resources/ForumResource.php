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

use Bonfire\Resources\Column;
use Bonfire\Resources\Fields\BelongsTo;
use Bonfire\Resources\Fields\Integer;
use Bonfire\Resources\Fields\Select;
use Bonfire\Resources\Fields\Text;
use Bonfire\Resources\Fields\Textarea;
use Bonfire\Resources\Fields\Toggle;
use Bonfire\Resources\Resource;
use CodeIgniter\Model;
use Koru\Models\ForumModel;

/**
 * The admin's forum tree: categories, forums and link forums. The list shows each forum's parent and sorts by any
 * column; the public index orders siblings by position.
 */
class ForumResource extends Resource
{
    public string $model      = ForumModel::class;
    public string $slug       = 'forums';
    public string $permission = 'koru.forums';
    public array $pages       = ['list', 'create', 'edit'];
    public array $search      = ['title'];

    public function title(): string
    {
        return lang('Koru.forums');
    }

    public function fields(): array
    {
        return [
            Select::make('type')->label(lang('Koru.type'))->validate('required|koru_forum_type[{id}]')->options([
                'category' => lang('Koru.typeCategory'),
                'forum'    => lang('Koru.typeForum'),
                'link'     => lang('Koru.typeLink'),
            ]),
            Text::make('title')->label(lang('Koru.title'))->validate('required|max_length[255]'),
            Text::make('slug')->label(lang('Koru.slug'))->validate('max_length[255]')->instructions(lang('Koru.slugHint')),
            BelongsTo::make('parent_id')->label(lang('Koru.parent'))->model(ForumModel::class)->title('title')
                ->validate('koru_forum_parent[{id}]')->instructions(lang('Koru.parentHint')),
            Integer::make('position')->label(lang('Koru.position'))->instructions(lang('Koru.positionHint')),
            Text::make('link_url')->label(lang('Koru.linkUrl'))->validate('max_length[255]|koru_link_url[fields.type]')->instructions(lang('Koru.linkUrlHint')),
            Toggle::make('is_open')->label(lang('Koru.isOpen')),
            Textarea::make('description')->label(lang('Koru.description')),
        ];
    }

    public function columns(): array
    {
        return [
            Column::make('title', lang('Koru.title')),
            Column::make('parent.title', lang('Koru.parent')),
            Column::make('type', lang('Koru.type')),
            Column::make('position', lang('Koru.position')),
        ];
    }

    /**
     * Each forum with its parent's title, for the Parent column.
     */
    public function query(Model $model): Model
    {
        return $model->select('koru_forums.*, parents.title AS parent_title')
            ->join('koru_forums parents', 'parents.id = koru_forums.parent_id', 'left');
    }

    public function beforeSave(array $data, mixed $record): array
    {
        if (($data['slug'] ?? '') === '') {
            $slug = url_title((string) ($data['title'] ?? ''), '-', true);
            // A title with no letters or digits, such as an emoji, makes no slug of its own.
            $data['slug'] = $slug === '' ? 'forum' : $slug;
        }

        return $data;
    }
}
