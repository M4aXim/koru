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

namespace Koru\Widgets;

use Bonfire\Dashboard\DashboardWidget;
use Bonfire\Dashboard\Size;
use Bonfire\Dashboard\SizeRange;
use Bonfire\Dashboard\WidgetField;
use Bonfire\Dashboard\WidgetValues;
use Bonfire\Users\Models\UserModel;

/**
 * The "Throttled visitors" dashboard widget: the guests' addresses and the members refused most in the last 24 hours.
 */
class ThrottledWidget implements DashboardWidget
{
    public function id(): string
    {
        return 'koru:throttled';
    }

    public function title(): string
    {
        return lang('Koru.throttledVisitors');
    }

    public function icon(): string
    {
        return 'fas fa-gauge-high';
    }

    public function group(): string
    {
        return lang('Koru.forum');
    }

    public function description(): string
    {
        return lang('Koru.throttledCard');
    }

    public function sizes(): SizeRange
    {
        return new SizeRange(Size::Half, Size::Third);
    }

    public function permission(): string
    {
        return 'koru.manage';
    }

    public function fields(): array
    {
        return [
            WidgetField::number('count', lang('Koru.throttledCount'), default: 5, min: 1, max: 20),
        ];
    }

    public function render(WidgetValues $values): string
    {
        $rows = service('throttleLog')->top((int) $values->get('count'));

        return view('Koru\Views\admin\throttled', [
            'title' => $this->title(),
            'rows'  => $rows,
            'names' => $this->names(array_column($rows, 'bucket')),
        ]);
    }

    /**
     * What to call each bucket: a guest's address, a bot's name, or a member's ID and name, as a username can look like an address.
     * A deleted member is left out.
     *
     * @param list<string> $buckets
     *
     * @return array<string, string>
     */
    private function names(array $buckets): array
    {
        $names   = [];
        $members = [];

        foreach ($buckets as $bucket) {
            [$kind, $id] = explode(':', $bucket, 2);

            if ($kind === 'user') {
                $members[] = (int) $id;
            } else {
                $names[$bucket] = $id;
            }
        }

        if ($members !== []) {
            foreach ((new UserModel())->whereIn('users.id', $members)->findAll() as $user) {
                $names["user:{$user->id}"] = trim("user:{$user->id} {$user->displayName()}");
            }
        }

        return $names;
    }
}
