<?php

namespace App\Services\JobSearch;

use App\Models\JobOffer;
use App\Models\JobSearchRun;
use App\Services\CodingAgentException;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class JobSearch
{
    public function __construct(private JobSearchAgent $agent) {}

    public function run(JobSearchRun $run): void
    {
        $deadline = microtime(true) + 275;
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

        if ($remaining <= 0) {
            $this->finish($run, $coverage, 'limit_reached');

            return;
        }

        if ($this->agent->executable($run->agent) === null) {
            $this->finish($run, $coverage, 'agent_unavailable', 'failed');

            return;
        }

        $knownUrls = JobOffer::query()->where('job_type_id', $run->job_type_id)
            ->latest('id')->limit(30)->pluck('listing_url')->all();

        try {
            $report = $this->agent->search($run, $knownUrls, $remaining, $deadline);
        } catch (CodingAgentException $exception) {
            $timedOut = microtime(true) >= $deadline;
            if ($coverage !== []) {
                $coverage[0]['status'] = 'partial';
                $coverage[0]['notes'][] = $exception->getMessage();
            }

            $this->finish($run, $coverage, $timedOut ? 'time_budget' : 'agent_failure', $timedOut ? 'completed' : 'failed');

            return;
        }

        $coverage = $this->reportedCoverage($coverage, $report['sources'] ?? []);

        foreach ($report['offers'] as $candidate) {
            if ($remaining === 0) {
                break;
            }

            if (! is_array($candidate)) {
                continue;
            }

            $source = $this->sourceIndex($candidate, $coverage);
            $offer = $this->offer($candidate, $coverage[$source]['name'] ?? null);
            if ($offer === null) {
                if ($source !== null) {
                    $coverage[$source]['unverified']++;
                }

                continue;
            }

            if ($this->admit($run, $offer)) {
                $remaining--;
                if ($source !== null) {
                    $coverage[$source]['admitted']++;
                }
            } elseif ($source !== null) {
                $coverage[$source]['duplicates']++;
            }
        }

        $reason = match (true) {
            $remaining === 0 => 'limit_reached',
            collect($coverage)->every(fn (array $source) => $source['status'] === 'exhausted') => 'sources_exhausted',
            default => 'partial_coverage',
        };

        $this->finish($run, $coverage, $reason);
    }

    private function offer(array $candidate, ?string $source): ?array
    {
        $title = $this->text($candidate['title'] ?? null);
        $url = $this->listingUrl($candidate['url'] ?? null);
        if ($title === null || $url === null) {
            return null;
        }

        $application = is_array($candidate['application'] ?? null) ? $candidate['application'] : [];
        $letterLimit = filter_var($candidate['cover_letter_max_length'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return [
            'title' => $title,
            'employer' => $this->text($candidate['employer'] ?? null) ?? 'Undisclosed employer',
            'url' => $url,
            'job_source' => $source,
            'description' => $this->text($candidate['description'] ?? null, 5500),
            'fit' => $this->text($candidate['fit'] ?? null, 500),
            'follow_up' => $this->text($candidate['follow_up'] ?? null, 1000),
            'published' => $this->text($candidate['published'] ?? null, 100),
            'deadline' => $this->text($candidate['deadline'] ?? null, 100),
            'posting_language' => $this->text($candidate['posting_language'] ?? null, 80),
            'cover_letter_language' => $this->text($candidate['cover_letter_language'] ?? null, 80),
            'cover_letter_max_length' => $letterLimit === false ? null : $letterLimit,
            'cover_letter_unaided' => ($candidate['cover_letter_unaided'] ?? null) === true,
            'location' => $this->details((array) ($candidate['location'] ?? [])),
            'employment_type' => $this->details($candidate['employment_type'] ?? null),
            'salary' => $this->details($candidate['salary'] ?? null),
            'application' => [
                'status' => $this->text($application['status'] ?? null, 40) ?? 'unverified',
                'url' => $this->listingUrl($application['url'] ?? null, stripTracking: false),
            ],
        ];
    }

    private function listingUrl(mixed $value, bool $stripTracking = true): ?string
    {
        if (! is_string($value) || strlen($value) > 2048) {
            return null;
        }

        try {
            $uri = new Uri(trim($value));
        } catch (InvalidArgumentException) {
            return null;
        }

        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '' || $uri->getUserInfo() !== '') {
            return null;
        }

        if ($stripTracking) {
            $query = array_filter(
                explode('&', $uri->getQuery()),
                fn (string $segment) => ! preg_match('/^(utm_[^=]*|gclid|fbclid|msclkid)$/i', urldecode(explode('=', $segment, 2)[0])),
            );
            $uri = $uri->withQuery(implode('&', $query))->withFragment('');
        }

        $url = (string) $uri;

        return strlen($url) <= 2048 ? $url : null;
    }

    private function reportedCoverage(array $coverage, mixed $reports): array
    {
        $statuses = ['exhausted', 'partial', 'unavailable', 'skipped', 'limit_reached'];

        foreach ((array) $reports as $report) {
            if (! is_array($report) || ($index = $this->sourceIndex($report, $coverage)) === null) {
                continue;
            }

            $coverage[$index]['status'] = in_array($report['status'] ?? null, $statuses, true) ? $report['status'] : 'partial';

            foreach (['pages', 'reviewed', 'unverified'] as $count) {
                $coverage[$index][$count] = max(0, is_int($report[$count] ?? null) ? $report[$count] : 0);
            }

            foreach (array_slice((array) ($report['notes'] ?? []), 0, 5) as $note) {
                if (($text = $this->text($note, 500)) !== null) {
                    $coverage[$index]['notes'][] = $text;
                }
            }

            foreach (array_slice((array) ($report['leads'] ?? []), 0, 10) as $lead) {
                if (! is_array($lead)) {
                    continue;
                }

                $url = $this->listingUrl($lead['url'] ?? null);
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

        foreach ($coverage as $index => $source) {
            if ($source['status'] === 'pending') {
                $coverage[$index]['status'] = 'partial';
                $coverage[$index]['notes'][] = 'The agent did not report coverage for this source.';
            }
        }

        return $coverage;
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
        try {
            return DB::transaction(function () use ($run, $offer): bool {
                $locked = JobSearchRun::query()->lockForUpdate()->findOrFail($run->id);

                if ($locked->status !== 'running' || $locked->offers()->count() >= $locked->max_results) {
                    return false;
                }

                $locked->offers()->create([
                    'job_type_id' => $run->job_type_id,
                    'title' => $offer['title'],
                    'employer' => $offer['employer'],
                    'listing_url' => $offer['url'],
                    'url_hash' => hash('sha256', $offer['url']),
                    'evidence' => $offer,
                    'admitted_at' => now(),
                ]);

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    private function finish(JobSearchRun $run, array $coverage, string $reason, string $status = 'completed'): void
    {
        $run->update([
            'status' => $status,
            'finish_reason' => $reason,
            'coverage' => $coverage,
            'finished_at' => now(),
        ]);
    }
}
