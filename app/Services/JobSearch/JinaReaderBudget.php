<?php

namespace App\Services\JobSearch;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class JinaReaderBudget
{
    public const REQUESTS_PER_MINUTE = 20;

    public const SOURCES_PER_RUN = 10;

    private const PREFIX = 'job-search:jina-reader:';

    public function reserve(int $runId, int $source): ?string
    {
        $cache = Cache::store('database');

        try {
            return $cache->lock(self::PREFIX.'budget', 10)->block(1, function () use ($cache, $runId, $source): ?string {
                $sourceKey = self::PREFIX.'sources:'.$runId;
                $rateKey = self::PREFIX.'requests';
                $sources = $cache->get($sourceKey, []);
                $newSource = ! in_array($source, $sources, true);
                if ($newSource && count($sources) >= self::SOURCES_PER_RUN) {
                    return 'Jina Reader reached this run’s limit of '.self::SOURCES_PER_RUN.' sources. Continue with normal browsing.';
                }

                $now = now();
                $timestamp = $now->getTimestampMs();
                $requests = array_values(array_filter(
                    $cache->get($rateKey, []),
                    static fn (int $sentAt): bool => $sentAt > $timestamp - 60_000,
                ));
                if (count($requests) >= self::REQUESTS_PER_MINUTE) {
                    return 'Jina Reader reached the shared limit of '.self::REQUESTS_PER_MINUTE.' requests per minute. Continue with normal browsing.';
                }

                $cache->put($rateKey, [...$requests, $timestamp], $now->copy()->addSeconds(65));
                if ($newSource) {
                    $cache->put($sourceKey, [...$sources, $source], $now->copy()->addHours(2));
                }

                return null;
            });
        } catch (LockTimeoutException) {
            return 'The Jina Reader budget is busy. Continue with normal browsing.';
        }
    }
}
