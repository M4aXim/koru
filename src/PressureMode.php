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

use CodeIgniter\Cache\CacheInterface;
use CodeIgniter\I18n\Time;

/**
 * Whether the forum is under pressure, when guests get only cached pages. An admin switches it on until they switch it
 * off, or the load does, by `Config\Koru::$pressureLimits`, until it has been lower for a while.
 */
class PressureMode
{
    /**
     * The setting that holds the admin's choice. Not in the cache, as clearing that would drop the shield.
     */
    private const string SETTING = 'Koru.pressure';

    private const string UNTIL_KEY = 'koru_pressure';
    private const string LOAD_KEY  = 'koru_load';

    /**
     * How many pages a minute must have for its average time to mean something.
     */
    private const int MIN_PAGES = 20;

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    public function isOn(): bool
    {
        return $this->isSwitchedOn() || $this->secondsLeft() > 0;
    }

    /**
     * Whether an admin switched it on, as opposed to the load.
     */
    public function isSwitchedOn(): bool
    {
        return (bool) setting(self::SETTING);
    }

    /**
     * Seconds until it ends by itself if the load drops now. 0 when the load didn't switch it on.
     */
    public function secondsLeft(): int
    {
        return max(0, (int) $this->cache->get(self::UNTIL_KEY) - Time::now()->getTimestamp());
    }

    public function switchOn(): void
    {
        setting()->set(self::SETTING, true);
    }

    /**
     * Ends it, whoever switched it on. The load can switch it on again, but only by what comes after this.
     */
    public function switchOff(): void
    {
        setting()->set(self::SETTING, false);
        $this->cache->delete(self::UNTIL_KEY);
        $this->cache->delete(self::LOAD_KEY);
    }

    /**
     * Describes the state, for an admin.
     */
    public function describe(): string
    {
        return match (true) {
            $this->isSwitchedOn()    => lang('Koru.pressureOn'),
            $this->secondsLeft() > 0 => lang('Koru.pressureAuto', [Time::now()->addSeconds($this->secondsLeft())->toDateTimeString()]),
            default                  => lang('Koru.pressureOff'),
        };
    }

    /**
     * Counts a throttled request. Each visitor counts for at most a tenth of the limit, so that one alone can't close
     * the forum to the others: each network, as one visitor can claim to be many bots, and each bucket, as one bot can
     * come from many networks.
     *
     * @param string $bucket whose it was, as in ThrottleLog
     */
    public function recordRefusal(string $bucket, string $address): void
    {
        $limit = config('Koru')->pressureLimits['refusals'];

        if ($limit !== null && $this->counts(IpAddress::network($address, 48), $limit) && $this->counts($bucket, $limit)) {
            $this->record(refusals: 1);
        }
    }

    /**
     * Whether this one hasn't had its tenth of the limit yet this minute.
     */
    private function counts(string $who, int $limit): bool
    {
        $key             = 'koru_load_' . md5($who);
        $minute          = intdiv(Time::now()->getTimestamp(), MINUTE);
        [$since, $count] = $this->cache->get($key) ?? [$minute, 0];
        $count           = $since === $minute ? $count + 1 : 1;

        if ($count > max(1, intdiv($limit, 10))) {
            return false;
        }

        $this->cache->save($key, [$minute, $count], MINUTE);

        return true;
    }

    /**
     * Counts a page that was built, as opposed to one from the cache, and the time that took.
     */
    public function recordPage(float $seconds): void
    {
        if (config('Koru')->pressureLimits['seconds'] !== null) {
            $this->record(pages: 1, seconds: $seconds);
        }
    }

    /**
     * Adds to this minute's load, and switches pressure mode on when that passes a limit. The counts are estimates, as
     * requests that arrive together can overwrite each other's.
     */
    private function record(int $refusals = 0, int $pages = 0, float $seconds = 0.0): void
    {
        $now    = Time::now()->getTimestamp();
        $minute = intdiv($now, MINUTE);
        $load   = $this->cache->get(self::LOAD_KEY);

        if (! is_array($load) || $load['minute'] !== $minute) {
            $load = ['minute' => $minute, 'refusals' => 0, 'pages' => 0, 'seconds' => 0.0];
        }

        $load['refusals'] += $refusals;
        $load['pages'] += $pages;
        $load['seconds'] += $seconds;
        $this->cache->save(self::LOAD_KEY, $load, MINUTE);

        $limits = config('Koru')->pressureLimits;
        $high   = ($limits['refusals'] !== null && $load['refusals'] >= $limits['refusals'])
            || ($limits['seconds'] !== null && $load['pages'] >= self::MIN_PAGES && $limits['seconds'] <= $load['seconds'] / $load['pages']);

        if (! $high) {
            return;
        }

        if (! $this->isOn()) {
            // In production, CodeIgniter logs nothing less than an error.
            log_message('error', sprintf('Koru switched pressure mode on: %d throttled requests and %d pages in %.1f s this minute.', $load['refusals'], $load['pages'], $load['seconds']));
        }

        $this->cache->save(self::UNTIL_KEY, $now + $limits['coolDown'], $limits['coolDown']);
    }
}
