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

use CodeIgniter\Config\BaseConfig;
use Koru\AuthorProvider;
use Koru\ChallengeProvider;
use Koru\PostingRule;
use Koru\Rendering\MarkdownRenderer;
use Koru\Rendering\Renderer;
use Koru\Usernames;

class Koru extends BaseConfig
{
    /**
     * The URI segment the public forum lives under, e.g. `forum` serves it at `/forum`.
     */
    public string $routePrefix = 'forum';

    /**
     * What the forum home shows: `feed` (recent discussions across all forums)
     * or `index` (categories with their forums).
     */
    public string $home = 'feed';

    /**
     * The site theme the public forum renders in.
     */
    public string $theme = 'App';

    /**
     * The theme layout Koru's views extend, and the section they fill.
     */
    public string $layout = 'master';

    public string $section = 'main';

    /**
     * How many topics a page of the feed, a forum or a tag lists.
     */
    public int $topicsPerPage = 25;

    /**
     * How many posts a topic page shows. Changing it moves posts to other pages, so old page links land elsewhere.
     */
    public int $postsPerPage = 20;

    /**
     * How deep `?page=N` goes in a topic list. Past it, an "Older topics" link pages on with a `?before=` cursor,
     * so a crawler can't make the database count past thousands of rows.
     */
    public int $maxTopicListPage = 10;

    /**
     * How many requests a minute each tier gets for each class of route, at least 1. `read` is forum and topic pages,
     * `expensive` is search and `?before=` pages, and `write` is anything that changes something. Guests share a budget
     * per IPv4 address or IPv6 /64 network, and members have one each.
     *
     * @var array<'guest'|'member'|'staff'|'trusted', array{read: int, expensive: int, write: int}>
     */
    public array $throttle = [
        'guest'   => ['read' => 120, 'expensive' => 20, 'write' => 10],
        'member'  => ['read' => 240, 'expensive' => 40, 'write' => 20],
        'trusted' => ['read' => 360, 'expensive' => 60, 'write' => 40],
        'staff'   => ['read' => 600, 'expensive' => 120, 'write' => 120],
    ];

    /**
     * The trust level a member needs for the `trusted` budgets. Staff are those with the `koru.moderate` permission.
     */
    public int $trustedLevel = 2;

    /**
     * What to do with bots, by a part of their user agent in any letter case. The first match counts. `block` refuses
     * them, and tells them so in robots.txt. `throttle` gives all requests of that bot together the `throttle` budget of
     * `$botLimits`. `allow` treats them as any guest, like the bots not named here.
     *
     * @var array<string, 'allow'|'block'|'throttle'>
     */
    public array $bots = [
        // Search engines, and fetchers that bring a person who asked an assistant.
        'Googlebot'        => 'allow',
        'bingbot'          => 'allow',
        'OAI-SearchBot'    => 'allow',
        'ChatGPT-User'     => 'allow',
        'Claude-SearchBot' => 'allow',
        'Claude-User'      => 'allow',
        'PerplexityBot'    => 'allow',
        'Perplexity-User'  => 'allow',
        // Crawlers that collect text to train AI models or to sell.
        'GPTBot'             => 'throttle',
        'ClaudeBot'          => 'throttle',
        'anthropic-ai'       => 'throttle',
        'CCBot'              => 'throttle',
        'Amazonbot'          => 'throttle',
        'meta-externalagent' => 'throttle',
        'meta-webindexer'    => 'throttle',
        'FacebookBot'        => 'throttle',
        'cohere-ai'          => 'throttle',
        'AI2Bot'             => 'throttle',
        'Diffbot'            => 'throttle',
        'ImagesiftBot'       => 'throttle',
        'omgili'             => 'throttle',
        'Timpibot'           => 'throttle',
        // Known for ignoring robots.txt.
        'Bytespider' => 'block',
    ];

    /**
     * How many requests a minute bots get, at least 1: `throttle` is for each bot that `$bots` throttles, from all its
     * addresses together, and `verified` is what each network of a search engine that `$verifySearchEngines` confirms
     * gets on top of a guest's limits.
     *
     * @var array<'throttle'|'verified', array{read: int, expensive: int, write: int}>
     */
    public array $botLimits = [
        'throttle' => ['read' => 30, 'expensive' => 2, 'write' => 1],
        'verified' => ['read' => 600, 'expensive' => 60, 'write' => 10],
    ];

    /**
     * Whether to check by reverse DNS that a visitor who claims to be Googlebot or Bingbot is, once they reach a guest's
     * limits, and give those that are the `verified` ones too. That request waits for the DNS server.
     */
    public bool $verifySearchEngines = false;

    /**
     * Whether pressure mode is on: guests then get only cached pages, and half their limits. What an admin chooses on
     * the Pressure mode page, or with `php spark koru:pressure`, replaces this.
     */
    public bool $pressure = false;

    /**
     * The load that switches pressure mode on by itself. `refusals` is how many throttled requests a minute, of which one
     * visitor's count for at most a tenth, and `seconds` the average time to build a page in a minute with 20 or more of
     * them. Null turns a limit off. Pressure mode ends once `coolDown` seconds have passed without either.
     *
     * @var array{refusals: int|null, seconds: float|null, coolDown: int}
     */
    public array $pressureLimits = ['refusals' => 600, 'seconds' => 2.0, 'coolDown' => 300];

    /**
     * A class that challenges the guests whom pressure mode would turn away, to let people in and keep scrapers out.
     *
     * @var class-string<ChallengeProvider>|null
     */
    public ?string $challenge = null;

    /**
     * The class that renders posts of each format, by the `body_format` of their rows. Members write `markdown`.
     *
     * @var array<string, class-string<Renderer>>
     */
    public array $renderers = ['markdown' => MarkdownRenderer::class];

    /**
     * The class that tells what name and badges to show for members. By default, that's their username and no badges.
     *
     * @var class-string<AuthorProvider>
     */
    public string $authors = Usernames::class;

    /**
     * A class that can refuse a new topic or reply, for a reason of the site's own.
     *
     * @var class-string<PostingRule>|null
     */
    public ?string $postingRule = null;
}
