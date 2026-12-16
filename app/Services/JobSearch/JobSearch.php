<?php

namespace App\Services\JobSearch;

use App\Models\JobSearchRun;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class JobSearch
{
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
            foreach ($coverage as &$source) {
                if ($remaining === 0 || microtime(true) >= $deadline) {
                    $source['status'] = 'skipped';

                    continue;
                }

                $source['status'] = 'searching';
                $run->update(['coverage' => $coverage]);
                $this->searchSource($run, $source, $hosts, $remaining, $deadline);
                $run->update(['coverage' => $coverage]);
            }
            unset($source);

            $reason = match (true) {
                $remaining === 0 => 'limit_reached',
                microtime(true) >= $deadline => 'time_budget',
                collect($coverage)->contains(fn (array $source) => $source['status'] !== 'exhausted') => 'partial_coverage',
                default => 'sources_exhausted',
            };
        } catch (JobSearchAgentException $exception) {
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
        array $hosts,
        int &$remaining,
        float $deadline,
    ): void {
        $indexUrl = $source['url'];
        $pageHosts = $hosts;
        $visitedPages = [];
        $visitedListings = [];
        $batch = [];

        while ($indexUrl && $remaining > 0 && microtime(true) < $deadline) {
            if (isset($visitedPages[$indexUrl])) {
                $this->note($source, 'Pagination returned to a page already checked.');
                break;
            }

            try {
                $index = $this->web->get($indexUrl, $pageHosts, $deadline);
            } catch (RuntimeException $exception) {
                $this->note($source, $exception->getMessage());
                break;
            }

            if ($index['status'] !== 200) {
                $this->note($source, 'The source page is unavailable (HTTP '.$index['status'].').');
                break;
            }

            if (isset($visitedPages[$index['url']])) {
                $this->note($source, 'Pagination redirected to a page already checked.');
                break;
            }

            $source['pages']++;
            $visitedPages[$indexUrl] = $visitedPages[$index['url']] = true;
            $pageHosts = [parse_url($index['url'], PHP_URL_HOST)];
            $page = new JobPage($index['url'], $index['body']);
            $listing = $page->listing();
            $links = $listing ? [$index['url']] : $page->candidates();

            if ($links === [] && ! $page->hasJobList()) {
                $this->note($source, 'No supported job list or active posting was available on this page.');
            }

            foreach ($links as $link) {
                if (microtime(true) >= $deadline) {
                    break;
                }

                $url = $this->web->normalize($link, $index['url']);
                if ($url === null || isset($visitedListings[$url])) {
                    continue;
                }

                $visitedListings[$url] = true;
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

            if ($remaining > 0 && (($next && ! $indexUrl) || (! $next && $page->hasMoreListings()))) {
                $this->note($source, 'This source has more listings without a supported next-page URL.');
            }
        }

        if ($batch !== [] && $remaining > 0 && microtime(true) < $deadline) {
            $this->assessBatch($run, $batch, $source, $hosts, $remaining, $deadline);
        }

        $source['status'] = match (true) {
            $remaining === 0 => 'limit_reached',
            $source['pages'] === 0 => 'unavailable',
            $indexUrl !== null || $source['notes'] !== [] || microtime(true) >= $deadline => 'partial',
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
        $url = $page['url'];
        $canonical = $document->canonical();
        $canonical = $canonical ? $this->web->normalize($canonical, $url) : null;

        if ($canonical && parse_url($canonical, PHP_URL_HOST) === parse_url($url, PHP_URL_HOST)) {
            $dropsQuery = parse_url($canonical, PHP_URL_PATH) === parse_url($url, PHP_URL_PATH)
                && parse_url($url, PHP_URL_QUERY) && ! parse_url($canonical, PHP_URL_QUERY);

            if (! $dropsQuery) {
                $url = $canonical;
            }
        }

        $application = $listing['application'];
        if ($application['status'] === 'link_present') {
            $application['url'] = $this->web->normalize($application['url'], $page['url']);
        } elseif ($application['status'] === 'email_gate') {
            $address = rawurldecode(explode('?', substr($application['url'], 7), 2)[0]);
            $application['url'] = filter_var($address, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$address : null;
        }

        $listing['application'] = $application;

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
                $this->recordLead($source, $candidate, 'Matches a listing URL already saved.');
            }
        }
    }

    private function checkApplication(array $candidate, array $hosts, float $deadline): array
    {
        $application = $candidate['application'];
        if ($application['status'] !== 'link_present') {
            return $application;
        }

        $url = $application['url'];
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
        try {
            return DB::transaction(function () use ($run, $candidate): bool {
                $locked = JobSearchRun::query()->lockForUpdate()->findOrFail($run->id);

                if ($locked->status !== 'running' || $locked->offers()->count() >= $locked->max_results) {
                    return false;
                }

                $locked->offers()->create([
                    'job_type_id' => $run->job_type_id,
                    'title' => $candidate['title'],
                    'employer' => $candidate['employer'],
                    'listing_url' => $candidate['url'],
                    'url_hash' => hash('sha256', $candidate['url']),
                    'evidence' => $candidate,
                    'admitted_at' => now(),
                ]);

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
