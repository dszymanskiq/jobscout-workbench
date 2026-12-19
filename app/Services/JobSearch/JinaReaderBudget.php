<?php

namespace App\Services\JobSearch;

use App\Models\JobSearchRun;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class JinaReaderBudget
{
    public const REQUESTS_PER_MINUTE = 20;

    public const SOURCES_PER_RUN = 10;

    private const PREFIX = 'job-search:jina-reader:';

    private const DEMAND_WINDOW_MS = 30_000;

    public function reserve(int $runId, int $source): ?string
    {
        $cache = Cache::store('database');

        try {
            return $cache->lock(self::PREFIX.'budget', 10)->block(1, function () use ($cache, $runId, $source): ?string {
                $sourceKey = self::PREFIX.'sources:'.$runId;
                $rateKey = self::PREFIX.'requests';
                $demandKey = self::PREFIX.'demand';
                $sources = $cache->get($sourceKey, []);
                $newSource = ! in_array($source, $sources, true);
                if ($newSource && count($sources) >= self::SOURCES_PER_RUN) {
                    return 'Jina Reader reached this run’s limit of '.self::SOURCES_PER_RUN.' sources. Continue with normal browsing.';
                }

                $now = now();
                $timestamp = $now->getTimestampMs();
                $requests = array_values(array_filter(
                    $cache->get($rateKey, []),
                    static fn (array|int $request): bool => (is_int($request) ? $request : $request['sent_at']) > $timestamp - 60_000,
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

                $remaining = self::REQUESTS_PER_MINUTE - count($requests);
                if ($remaining <= 0) {
                    return 'Jina Reader reached the shared limit of '.self::REQUESTS_PER_MINUTE.' requests per minute. Continue with normal browsing.';
                }
                if ($remaining <= $this->reservedForOtherRuns($runId, $requests, array_keys($demand))) {
                    return 'Jina Reader is reserving requests for other active searches. Continue with normal browsing.';
                }

                $cache->put($rateKey, [...$requests, ['run_id' => $runId, 'sent_at' => $timestamp]], $now->copy()->addSeconds(65));
                if ($newSource) {
                    $cache->put($sourceKey, [...$sources, $source], $now->copy()->addHours(2));
                }

                return null;
            });
        } catch (LockTimeoutException) {
            return 'The Jina Reader budget is busy. Continue with normal browsing.';
        }
    }

    private function reservedForOtherRuns(int $runId, array $requests, array $competingRuns): int
    {
        $usage = array_count_values(array_column($requests, 'run_id'));
        $currentUsage = $usage[$runId] ?? 0;

        // Preserve enough capacity for competing runs to catch up with this run's current usage.
        return array_sum(array_map(
            static fn (int $id): int => max(0, $currentUsage - ($usage[$id] ?? 0)),
            $competingRuns,
        ));
    }
}
