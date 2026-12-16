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
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;

/**
 * Who was throttled in the last day, in `koru_throttled`. Refusals are counted in the cache and written in batches that
 * grow with the count, so that a flood of requests doesn't become a flood of database writes.
 */
class ThrottleLog
{
    public function __construct(private readonly BaseConnection $db, private readonly CacheInterface $cache)
    {
    }

    public function record(string $bucket, string $class): void
    {
        log_message('warning', "Koru throttled {$bucket} ({$class})");

        $now                       = Time::now();
        $hour                      = $now->format('Y-m-d H');
        $key                       = 'koru_refused_' . md5("{$bucket} {$class}");
        [$since, $total, $written] = $this->cache->get($key) ?? [$hour, 0, 0];

        // Counted per hour, so that the batches of someone who never stops stay small enough to keep showing.
        if ($since !== $hour) {
            $total = $written = 0;
        }

        $total++;
        $table = $this->db->table('koru_throttled');

        if ($total === 1) {
            $table->where('created_at <', $now->subDays(1)->toDateTimeString())->delete();
        }

        // At most a fifth of the hour's refusals wait in the cache.
        if (($total - $written) * 5 >= $total) {
            $table->insert([
                // A bot's name can be longer than the column.
                'bucket'      => mb_substr($bucket, 0, 50),
                'route_class' => $class,
                'refusals'    => $total - $written,
                'created_at'  => $now->toDateTimeString(),
            ]);
            $written = $total;
        }

        $this->cache->save($key, [$hour, $total, $written], HOUR);
    }

    /**
     * The buckets refused most often in the last 24 hours. The counts are estimates, as requests that arrive together
     * can overwrite each other's count, and the last ones wait in the cache.
     *
     * @return list<object{bucket: string, route_class: string, total: int|string}>
     */
    public function top(int $limit): array
    {
        return $this->db->table('koru_throttled')
            ->select('bucket, route_class')
            ->selectSum('refusals', 'total')
            ->where('created_at >=', Time::now()->subDays(1)->toDateTimeString())
            ->groupBy('bucket, route_class')
            ->orderBy('total', 'desc')
            ->limit($limit)
            ->get()
            ->getResult();
    }
}
