<?php

namespace App\Services\JobSearch;

use App\Models\JobSearchRun;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class JinaReaderBudget
{
    public const REQUESTS_PER_MINUTE = 20;

    private const RATE_WINDOW_MS = 60_000;

    private const PREFIX = 'job-search:jina-reader:';

    private const DEMAND_WINDOW_MS = 30_000;

    /** @return array{status: string, shared_requests_remaining?: int, run_requests_last_minute?: int, retry_after_seconds?: int} */
    public function reserve(int $runId): array
    {
        $cache = Cache::store('database');

        try {
            return $cache->lock(self::PREFIX.'budget', 10)->block(1, function () use ($cache, $runId): array {
                $rateKey = self::PREFIX.'requests';
                $demandKey = self::PREFIX.'demand';

                $now = now();
                $timestamp = $now->getTimestampMs();
                $requests = array_values(array_filter(
                    $cache->get($rateKey, []),
                    static fn (array|int $request): bool => (is_int($request) ? $request : $request['sent_at']) > $timestamp - self::RATE_WINDOW_MS,
                ));
                $demand = array_filter(
                    $cache->get($demandKey, []),
                    static fn (int $askedAt): bool => $askedAt > $timestamp - self::DEMAND_WINDOW_MS,
                );
                $demand[$runId] = $timestamp;
                if (count($demand) > 1) {
                    $activeRuns = JobSearchRun::whereKey(array_keys($demand))->where('status', 'running')->pluck('id');
                    $demand = array_intersect_key($demand, array_fill_keys($activeRuns->all(), true));
                }
                $cache->put($demandKey, $demand, $now->copy()->addSeconds(31));

                $remaining = max(0, self::REQUESTS_PER_MINUTE - count($requests));
                $usage = array_count_values(array_column($requests, 'run_id'));
                $runUsage = $usage[$runId] ?? 0;
                // Preserve capacity for competing runs to catch up with this run's usage.
                $behind = array_filter($demand, static fn (int $id): bool => ($usage[$id] ?? 0) < $runUsage, ARRAY_FILTER_USE_KEY);
                $reserved = array_sum(array_map(
                    static fn (int $id): int => $runUsage - ($usage[$id] ?? 0),
                    array_keys($behind),
                ));

                if ($remaining <= $reserved) {
                    $sentTimes = array_map(
                        static fn (array|int $request): int => is_int($request) ? $request : $request['sent_at'],
                        $requests,
                    );
                    $nextSlot = min($sentTimes) + self::RATE_WINDOW_MS;
                    if ($remaining > 0) {
                        $nextSlot = min($nextSlot, min($behind) + self::DEMAND_WINDOW_MS);
                    }

                    return [
                        'status' => $remaining === 0 ? 'rate_limited' : 'shared_capacity',
                        'shared_requests_remaining' => $remaining,
                        'run_requests_last_minute' => $runUsage,
                        'retry_after_seconds' => max(1, (int) ceil(($nextSlot - $timestamp) / 1000)),
                    ];
                }

                $cache->put($rateKey, [...$requests, ['run_id' => $runId, 'sent_at' => $timestamp]], $now->copy()->addSeconds(65));

                return [
                    'status' => 'reserved',
                    'shared_requests_remaining' => $remaining - 1,
                    'run_requests_last_minute' => $runUsage + 1,
                ];
            });
        } catch (LockTimeoutException) {
            return ['status' => 'budget_busy', 'retry_after_seconds' => 1];
        }
    }
}
