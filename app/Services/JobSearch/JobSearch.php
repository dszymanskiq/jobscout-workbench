<?php

namespace App\Services\JobSearch;

use App\Models\JobOffer;
use App\Models\JobSearchRun;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class JobSearch
{
    private const MAX_INDEX_PAGES = 4;

    private const MAX_CARDS_PER_SOURCE = 30;

    private const BATCH_SIZE = 6;

    public function __construct(private PublicJobWeb $web, private JobSearchAgent $agent) {}

    public function run(JobSearchRun $run): void
    {
        $deadline = microtime(true) + 275;
        $hosts = $run->profile['allow_other_websites'] ? [] : $this->sourceHosts($run->sources);
        $remaining = $run->max_results - $run->offers()->count();
        $coverage = array_map(fn (array $source) => [
            'name' => $source['name'],
            'url' => $source['search_url'] ?? $source['url'],
            'status' => 'pending',
            'pages' => 0,
            'reviewed' => 0,
            'admitted' => 0,
            'duplicates' => 0,
            'unverified' => 0,
            'notes' => [],
        ], $run->sources);
        $reason = 'sources_exhausted';
        $status = 'completed';

        if ($this->agent->executable($run->agent) === null) {
            $run->update([
                'status' => 'failed',
                'finish_reason' => 'agent_unavailable',
                'coverage' => $coverage,
                'finished_at' => now(),
            ]);

            return;
        }

        try {
            foreach ($coverage as $index => &$source) {
                if ($remaining === 0 || microtime(true) >= $deadline) {
                    $source['status'] = 'skipped';

                    continue;
                }

                $source['status'] = 'searching';
                $run->update(['coverage' => $coverage]);
                $this->searchSource($run, $source, $run->sources[$index]['id'] === null, $hosts, $remaining, $deadline);
                $run->update(['coverage' => $coverage]);
            }
            unset($source);

            $reason = match (true) {
                $remaining === 0 => 'limit_reached',
                microtime(true) >= $deadline => 'time_budget',
                collect($coverage)->contains(fn (array $source) => $source['status'] !== 'exhausted') => 'partial_coverage',
                default => 'sources_exhausted',
            };
        } catch (RuntimeException $exception) {
            $timedOut = microtime(true) >= $deadline;
            $status = $timedOut ? 'completed' : 'failed';
            $reason = $timedOut ? 'time_budget' : 'agent_failure';
            $source['status'] = 'partial';
            $this->note($source, $exception->getMessage());
            unset($source);
        }

        $run->update([
            'status' => $status,
            'finish_reason' => $reason,
            'coverage' => $coverage,
            'finished_at' => now(),
        ]);
    }

    private function searchSource(
        JobSearchRun $run,
        array &$source,
        bool $discovery,
        array $hosts,
        int &$remaining,
        float $deadline,
    ): void {
        $indexUrl = $source['url'];
        $visited = [];
        $batch = [];
        $limited = false;

        while ($indexUrl && $remaining > 0 && microtime(true) < $deadline
            && $source['pages'] < self::MAX_INDEX_PAGES && $source['reviewed'] < self::MAX_CARDS_PER_SOURCE) {
            if (isset($visited[$indexUrl])) {
                $limited = true;
                break;
            }

            $visited[$indexUrl] = true;
            try {
                $index = $this->web->get($indexUrl, $hosts, $deadline);
            } catch (RuntimeException $exception) {
                $this->note($source, $exception->getMessage());
                break;
            }

            $source['pages']++;
            $page = new JobPage($index['url'], $index['body']);
            $listing = $page->listing();
            $links = $listing ? [$index['url']] : $page->candidates($discovery);

            if ($links === [] && ! $page->hasJobList()) {
                $this->note($source, 'No supported job list or active posting was available on this page.');
            }

            foreach ($links as $link) {
                if ($source['reviewed'] >= self::MAX_CARDS_PER_SOURCE || microtime(true) >= $deadline) {
                    $limited = true;
                    break;
                }

                $url = $this->web->normalize($link, $index['url']);
                if ($url === null || (isset($visited[$url]) && $listing === null)) {
                    continue;
                }

                $visited[$url] = true;
                $source['reviewed']++;
                $candidate = $listing
                    ? $this->candidate($index, $page, $listing)
                    : $this->readCandidate($url, $hosts, $deadline, $source);

                if ($candidate !== null) {
                    $batch[] = $candidate;
                }

                if (count($batch) === self::BATCH_SIZE) {
                    $this->assessBatch($run, $batch, $source, $hosts, $remaining, $deadline);
                    $batch = [];
                }

                if ($remaining === 0) {
                    break;
                }
            }

            $next = $page->next();
            $indexUrl = $next ? $this->web->normalize($next, $index['url']) : null;
        }

        if ($batch !== [] && $remaining > 0 && microtime(true) < $deadline) {
            $this->assessBatch($run, $batch, $source, $hosts, $remaining, $deadline);
        }

        $source['status'] = match (true) {
            $remaining === 0 => 'limit_reached',
            $source['pages'] === 0 => 'unavailable',
            $limited || $indexUrl !== null || $source['notes'] !== [] || microtime(true) >= $deadline => 'partial',
            default => 'exhausted',
        };
    }

    private function readCandidate(string $url, array $hosts, float $deadline, array &$source): ?array
    {
        try {
            $page = $this->web->get($url, $hosts, $deadline);
        } catch (RuntimeException $exception) {
            $source['unverified']++;
            $this->note($source, $exception->getMessage());

            return null;
        }

        $document = new JobPage($page['url'], $page['body']);
        $listing = $document->listing();
        if ($listing === null) {
            $source['unverified']++;

            return null;
        }

        return $this->candidate($page, $document, $listing);
    }

    private function candidate(array $page, JobPage $document, array $listing): array
    {
        $canonical = $document->canonical();
        $canonical = $canonical ? $this->web->normalize($canonical, $page['url']) : null;
        $url = $canonical && parse_url($canonical, PHP_URL_HOST) === parse_url($page['url'], PHP_URL_HOST)
            ? $canonical : $page['url'];

        return $listing + ['url' => $url, 'checked_url' => $page['url']];
    }

    private function assessBatch(
        JobSearchRun $run,
        array $batch,
        array &$source,
        array $hosts,
        int &$remaining,
        float $deadline,
    ): void {
        if (microtime(true) >= $deadline) {
            return;
        }

        $decisions = $this->agent->assess($run->agent, $run->profile, $batch, $deadline);

        foreach ($batch as $index => $candidate) {
            if ($remaining === 0 || microtime(true) >= $deadline) {
                return;
            }

            $decision = $decisions[$index];
            if ($decision['result'] !== 'match') {
                if ($decision['result'] === 'uncertain') {
                    $source['unverified']++;
                    $this->recordLead($source, $candidate, $decision['reason']);
                }

                continue;
            }

            $candidate['fit'] = $decision['reason'];
            $candidate['job_source'] = $source['name'];
            $candidate['application'] = $this->checkApplication($candidate, $hosts, $deadline);

            if ($this->admit($run, $candidate)) {
                $remaining--;
                $source['admitted']++;
            } else {
                $source['duplicates']++;
                $this->recordLead($source, $candidate, 'Matches an existing posting identity.');
            }
        }
    }

    private function checkApplication(array $candidate, array $hosts, float $deadline): array
    {
        $application = $candidate['application'];
        if ($application['status'] !== 'link_present') {
            return $application;
        }

        $url = $this->web->normalize($application['url'], $candidate['checked_url']);
        try {
            $response = $url ? $this->web->get($url, $hosts, $deadline) : null;
        } catch (RuntimeException) {
            $response = null;
        }

        return [
            'url' => $response['url'] ?? $url,
            'status' => match ($response['status'] ?? null) {
                404, 410 => 'inactive',
                null => 'unverified_link',
                default => 'public_page',
            },
        ];
    }

    private function admit(JobSearchRun $run, array $candidate): bool
    {
        $identity = $candidate['posting_id'] ? parse_url($candidate['url'], PHP_URL_HOST).'|'.$candidate['posting_id'] : null;
        $fingerprint = Str::lower(Str::squish(implode('|', [
            $candidate['employer'], $candidate['title'], $candidate['description'],
            json_encode($candidate['location'], JSON_INVALID_UTF8_SUBSTITUTE),
        ])));

        try {
            return DB::transaction(function () use ($run, $candidate, $identity, $fingerprint): bool {
                $locked = JobSearchRun::query()->lockForUpdate()->findOrFail($run->id);

                if ($locked->status !== 'running' || $locked->offers()->count() >= $locked->max_results) {
                    return false;
                }

                $locked->offers()->save(new JobOffer([
                    'job_type_id' => $run->job_type_id,
                    'title' => $candidate['title'],
                    'employer' => $candidate['employer'],
                    'listing_url' => $candidate['url'],
                    'url_hash' => hash('sha256', $candidate['url']),
                    'source_identity' => $identity ? hash('sha256', $identity) : null,
                    'posting_fingerprint' => hash('sha256', $fingerprint),
                    'evidence' => $candidate,
                    'admitted_at' => now(),
                ]));

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    private function sourceHosts(array $sources): array
    {
        $hosts = [];
        foreach ($sources as $source) {
            foreach (array_filter([$source['url'], $source['search_url']]) as $url) {
                if ($normalized = $this->web->normalize($url)) {
                    $hosts[] = parse_url($normalized, PHP_URL_HOST);
                }
            }
        }

        // An invalid configured URL must never turn a restricted run into an unrestricted one.
        return $hosts ?: [''];
    }

    private function recordLead(array &$source, array $candidate, string $reason): void
    {
        if (count($source['leads'] ?? []) < 10) {
            $source['leads'][] = [
                'title' => $candidate['title'],
                'url' => $candidate['url'],
                'reason' => $reason,
            ];
        }
    }

    private function note(array &$source, string $message): void
    {
        if (count($source['notes']) < 5 && ! in_array($message, $source['notes'], true)) {
            $source['notes'][] = $message;
        }
    }
}
