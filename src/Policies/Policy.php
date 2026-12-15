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

namespace Koru\Policies;

use InvalidArgumentException;

/**
 * Decides what the current user, or a guest, may do. Controllers, models and views all ask here, as
 * `service('koruPolicy')->can('forums.start', $forum)`. Ported from forum-example.
 */
class Policy
{
    /**
     * @var array<string, object>
     */
    private readonly array $policies;

    public function __construct(ForumAccess $access)
    {
        $this->policies = ['forums' => new ForumPolicy($access), 'topics' => new TopicPolicy($access)];
    }

    /**
     * Asks the policy named by the first part of `$action`, through its method named by the second. The method gets the
     * current user, null for a guest, then `$args`.
     *
     * @throws InvalidArgumentException when no policy decides the action
     */
    public function can(string $action, mixed ...$args): bool
    {
        [$name, $method] = explode('.', $action, 2) + [1 => ''];
        $policy          = $this->policies[$name] ?? null;

        if ($policy === null || ! method_exists($policy, $method)) {
            throw new InvalidArgumentException("No policy decides `{$action}`.");
        }

        return $policy->{$method}(auth()->user(), ...$args);
    }
}
