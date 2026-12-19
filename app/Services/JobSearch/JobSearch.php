<?php

namespace App\Services\JobSearch;

use App\Enums\CodingAgent;
use App\Models\JobOffer;
use App\Models\JobSearchRun;
use App\Models\JobSource;
use App\Models\User;
use App\Services\CodingAgentException;
use App\Support\JobListingUrl;
use App\Support\PostingLanguage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JobSearch
{
    public function __construct(private JobSearchAgent $agent) {}

    public function run(JobSearchRun $run): void
    {
        $deadline = microtime(true) + 275;
        $remaining = $run->max_results - $run->offers()->count();
        if ($remaining <= 0) {
            $this->finish($run, reason: 'limit_reached');

            return;
        }

        if ($this->agent->executable($run->agent) === null) {
            $this->finish($run, reason: 'agent_unavailable', status: 'failed');

            return;
        }

        $knownUrls = JobOffer::where('job_type_id', $run->job_type_id)
            ->whereRelation('jobSearchRun', 'user_id', $run->user_id)
            ->latest('id')->limit(30)->pluck('listing_url')->all();

        try {
            $report = $this->agent->search($run, $knownUrls, $remaining, $deadline);
        } catch (CodingAgentException $exception) {
            $timedOut = $exception->getPrevious() instanceof ProcessTimedOutException || microtime(true) >= $deadline;
            $this->finish(
                $run,
                reason: $timedOut ? 'time_budget' : 'agent_failure',
                status: $timedOut ? 'completed' : 'failed',
                error: $exception->getMessage(),
            );

            return;
        }

        if (! empty($report['offers'])) {
            $this->saveOffers($run, $report['offers']);
        }

        $this->finish($run, $report['sources'] ?? []);
    }

    public function reportProgress(int $runId, array $progress): bool
    {
        return DB::transaction(function () use ($runId, $progress): bool {
            $run = JobSearchRun::whereKey($runId)->where('agent', CodingAgent::Codex)
                ->where('status', 'running')->whereNotNull('user_id')->lockForUpdate()->first();
            if ($run === null) {
                return false;
            }

            $coverage = $run->coverage ?? $run->initialCoverage();
            $index = $this->sourceIndex($progress, $coverage);
            if ($index === null) {
                return false;
            }

            if (in_array($coverage[$index]['status'], ['pending', 'searching'], true)) {
                $coverage[$index]['status'] = $progress['status'];
                $this->updateSourcePriority($run, $index, $coverage[$index], $progress);
            }
            if ($coverage[$index]['status'] !== 'skipped_limit') {
                $this->recordCounts($coverage[$index], $progress);
            }

            $run->update(['coverage' => $coverage]);

            return true;
        }, attempts: 3);
    }

    /**
     * @return array{results: list<string>, remaining: int}|null
     */
    public function saveOffers(JobSearchRun $run, array $candidates, bool $requireSource = false, ?array $progress = null): ?array
    {
        return DB::transaction(function () use ($run, $candidates, $requireSource, $progress): ?array {
            if ($run->user_id !== null) {
                // Serialize duplicate checks and inserts across this user's search runs.
                User::whereKey($run->user_id)->lockForUpdate()->first(['id']);
            }
            $locked = JobSearchRun::lockForUpdate()->findOrFail($run->id);

            if ($locked->status !== 'running') {
                return null;
            }

            $coverage = $locked->coverage ?? $locked->initialCoverage();
            $progressSource = $this->sourceIndex($progress ?? [], $coverage);
            $remaining = max(0, $locked->max_results - $locked->offers()->count());
            $results = [];
            foreach ($candidates as $candidate) {
                $candidate = is_array($candidate) ? $candidate : [];
                $source = $this->sourceIndex($candidate, $coverage);
                $offer = $requireSource && $source === null ? null : $this->offer($candidate, $coverage[$source]['name'] ?? null);
                $result = match (true) {
                    $remaining === 0 => 'limit_reached',
                    $offer === null => 'invalid',
                    default => $this->admit($locked, $offer) ? 'saved' : 'duplicate',
                };
                $results[] = $result;
                if ($result === 'saved') {
                    $remaining--;
                }
                if ($source === null || $result === 'limit_reached') {
                    continue;
                }

                if ($remaining === 0) {
                    $coverage[$source]['status'] = 'limit_reached';
                    if ($requireSource) {
                        foreach ($coverage as $index => $entry) {
                            if ($index > $source && $entry['status'] === 'pending') {
                                $coverage[$index]['status'] = 'skipped_limit';
                            }
                        }
                    }
                } elseif ($coverage[$source]['status'] === 'pending') {
                    $coverage[$source]['status'] = 'searching';
                }
                $count = match ($result) {
                    'saved' => 'admitted',
                    'duplicate' => 'duplicates',
                    'invalid' => 'unverified',
                };
                $coverage[$source][$count]++;
                if ($source === $progressSource) {
                    $this->recordCounts($coverage[$source], $progress);
                    $progressSource = null;
                }
            }

            $locked->update(['coverage' => $coverage]);

            return ['results' => $results, 'remaining' => $remaining];
        }, attempts: 3);
    }

    private function offer(array $candidate, ?string $source): ?array
    {
        $title = $this->text($candidate['title'] ?? null);
        $url = JobListingUrl::normalize($candidate['url'] ?? null);
        if ($title === null || $url === null || JobListingUrl::isSignInPage($url)) {
            return null;
        }

        $application = is_array($candidate['application'] ?? null) ? $candidate['application'] : [];
        $applicationStatus = $this->text($application['status'] ?? null, 40) ?? 'unverified';
        $applicationUrl = JobListingUrl::normalize($application['url'] ?? null, stripTracking: false);
        if ($applicationUrl !== null && JobListingUrl::isGatedApplication($applicationUrl, $applicationStatus)) {
            $applicationStatus = 'sign_in_required';
        }
        $questions = $application['questions'] ?? [];
        $deadline = $candidate['deadline'] ?? null;
        $deadlineEvidence = $this->text($candidate['deadline_evidence'] ?? null, 1000);
        if ($deadlineEvidence === null || ! is_string($deadline)
            || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $deadline, $date)
            || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            $deadline = $deadlineEvidence = null;
        }

        return [
            'title' => $title,
            'employer' => $this->text($candidate['employer'] ?? null) ?? 'Undisclosed employer',
            'url' => $url,
            'job_source' => $source,
            'description' => $this->text($candidate['description'] ?? null, 5500),
            'fit' => $this->text($candidate['fit'] ?? null, 500),
            'follow_up' => $this->text($candidate['follow_up'] ?? null, 1000),
            'published' => $this->text($candidate['published'] ?? null, 100),
            'deadline' => $deadline,
            'deadline_evidence' => $deadlineEvidence,
            'posting_language' => PostingLanguage::code($this->text($candidate['posting_language'] ?? null, 80)),
            'location' => $this->details((array) ($candidate['location'] ?? [])),
            'employment_type' => $this->details($candidate['employment_type'] ?? null),
            'salary' => $this->details($candidate['salary'] ?? null),
            'application' => [
                'status' => $applicationStatus,
                'url' => $applicationStatus === 'sign_in_required' ? null : $applicationUrl,
                'questions' => collect(is_array($questions) && array_is_list($questions) ? $questions : [])
                    ->map(fn (mixed $question) => $this->text($question, 2000))
                    ->filter(fn (?string $question) => $question !== null)
                    ->uniqueStrict()->values()->all(),
            ],
        ];
    }

    private function updateSourcePriority(JobSearchRun $run, int $index, array &$coverage, array $report): void
    {
        $status = $coverage['status'];
        $defer = $status === 'unavailable' || ($status === 'partial' && ($report['defer_source'] ?? false) === true);
        $sourceId = $run->sources[$index]['id'] ?? null;
        if ((! $defer && $status !== 'exhausted') || $sourceId === null
            || $run->agent !== CodingAgent::Codex || $run->user_id === null) {
            return;
        }

        $source = JobSource::whereKey($sourceId)->where('enabled', true)
            ->where(fn ($query) => $query->global()->orWhere('job_type_id', $run->job_type_id))
            ->lockForUpdate()->first();
        if ($source === null || ($source->search_url ?? $source->url) !== $coverage['url']) {
            return;
        }

        $key = ['job_type_id' => $run->job_type_id, 'job_source_id' => $source->id];
        $deferred = DB::table('job_type_deferred_sources');
        if ($defer) {
            $deferred->upsert($key + ['starting_url' => $coverage['url']], array_keys($key), ['starting_url']);
            $note = 'Scheduled last in future searches for this job type.';
            if (! in_array($note, $coverage['notes'], true)) {
                $coverage['notes'][] = $note;
            }
        } else {
            $deferred->where($key)->delete();
        }
    }

    private function reportedCoverage(JobSearchRun $run, array $coverage, mixed $reports): array
    {
        $statuses = ['exhausted', 'partial', 'unavailable', 'skipped'];

        foreach ((array) $reports as $report) {
            if (! is_array($report) || ($index = $this->sourceIndex($report, $coverage)) === null) {
                continue;
            }

            if ($coverage[$index]['status'] === 'skipped_limit') {
                continue;
            }
            $status = in_array($report['status'] ?? null, $statuses, true) ? $report['status'] : 'partial';
            if (in_array($coverage[$index]['status'], ['pending', 'searching', 'partial'], true)) {
                $coverage[$index]['status'] = $status;
                $this->updateSourcePriority($run, $index, $coverage[$index], $report);
            }
            $this->recordCounts($coverage[$index], $report);
            $coverage[$index]['unverified'] += max(0, is_int($report['unverified'] ?? null) ? $report['unverified'] : 0);

            foreach (array_slice((array) ($report['notes'] ?? []), 0, 5) as $note) {
                if (($text = $this->text($note, 500)) !== null) {
                    $coverage[$index]['notes'][] = $text;
                }
            }

            foreach (array_slice((array) ($report['leads'] ?? []), 0, 10) as $lead) {
                if (! is_array($lead)) {
                    continue;
                }

                $url = JobListingUrl::normalize($lead['url'] ?? null);
                $reason = $this->text($lead['reason'] ?? null, 500);
                if ($url !== null && $reason !== null) {
                    $coverage[$index]['leads'][] = [
                        'url' => $url,
                        'title' => $this->text($lead['title'] ?? null) ?? $url,
                        'reason' => $reason,
                    ];
                }
            }
        }

        return $coverage;
    }

    private function recordCounts(array &$source, array $report): void
    {
        foreach (['pages', 'reviewed'] as $count) {
            if (is_int($report[$count] ?? null)) {
                $source[$count] = max($source[$count] ?? 0, $report[$count]);
            }
        }
    }

    private function sourceIndex(array $item, array $coverage): ?int
    {
        $index = $item['source'] ?? null;

        return is_int($index) && isset($coverage[$index]) ? $index : null;
    }

    private function details(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map($this->details(...), $value),
            is_string($value) => $this->text($value),
            is_float($value) && ! is_finite($value) => null,
            default => $value,
        };
    }

    private function text(mixed $value, int $length = 255): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = Str::of($value)
            ->replaceMatches('~</(?:p|li|div|h[1-6])>|<br\s*/?>~i', ' ')
            ->stripTags()
            ->value();

        $text = Str::of(html_entity_decode($text, ENT_QUOTES | ENT_HTML5))
            ->replaceMatches('/[\x00-\x08\x0E-\x1F\x7F]/', '')
            ->squish()
            ->substr(0, $length)
            ->value();

        return $text === '' ? null : $text;
    }

    private function admit(JobSearchRun $run, array $offer): bool
    {
        if ($run->user_id !== null) {
            [$match] = JobOfferDuplicates::check($run->user_id, [[
                'url' => $offer['url'],
                'application_url' => $offer['application']['url'],
            ]]);
            if ($match['status'] === 'already_saved') {
                return false;
            }
        }

        try {
            $run->offers()->create([
                'job_type_id' => $run->job_type_id,
                'title' => $offer['title'],
                'employer' => $offer['employer'],
                'listing_url' => $offer['url'],
                'url_hash' => hash('sha256', $offer['url']),
                'evidence' => $offer,
                'admitted_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function finish(
        JobSearchRun $run,
        mixed $reports = [],
        ?string $reason = null,
        string $status = 'completed',
        ?string $error = null,
    ): void {
        DB::transaction(function () use ($run, $reports, $reason, $status, $error): void {
            $locked = JobSearchRun::lockForUpdate()->findOrFail($run->id);
            if ($locked->status !== 'running') {
                return;
            }

            $coverage = $this->reportedCoverage($locked, $locked->coverage ?? $locked->initialCoverage(), $reports);
            foreach ($coverage as &$source) {
                if ($source['status'] === 'pending') {
                    $source['status'] = 'unreported';
                } elseif ($source['status'] === 'searching') {
                    $source['status'] = 'partial';
                    $source['notes'][] = 'No final update was received for this source.';
                }
            }
            unset($source);
            if ($error !== null && $coverage !== []) {
                $coverage[0]['notes'] = [$error, ...$coverage[0]['notes']];
            }

            $locked->update([
                'status' => $status,
                'finish_reason' => $reason ?? match (true) {
                    $locked->offers()->count() >= $locked->max_results => 'limit_reached',
                    collect($coverage)->every(fn (array $source) => $source['status'] === 'exhausted') => 'sources_exhausted',
                    default => 'partial_coverage',
                },
                'coverage' => $coverage,
                'finished_at' => now(),
            ]);
        }, attempts: 3);
    }
}
