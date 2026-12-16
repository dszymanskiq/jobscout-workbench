<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobSearchOfferResource;
use App\Http\Resources\JobSearchRunResource;
use App\Jobs\RunJobSearch;
use App\Models\JobSearchRun;
use App\Models\JobSource;
use App\Models\JobType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class JobSearchRunController extends Controller
{
    public function show(JobSearchRun $jobSearchRun): Response
    {
        $jobSearchRun->loadCount('offers');

        return Inertia::render('job-search-runs/Show', [
            'run' => JobSearchRunResource::make($jobSearchRun)->resolve(),
            'offers' => fn () => JobSearchOfferResource::collection(
                $jobSearchRun->offers()->orderBy('id')->paginate(15),
            ),
            'reportingTimezone' => config('search.reporting_timezone'),
        ]);
    }

    public function store(Request $request, JobType $jobType): RedirectResponse
    {
        DB::transaction(function () use ($request, $jobType): void {
            $type = JobType::query()->lockForUpdate()->findOrFail($jobType->id);

            if ($type->searchRuns()->active()->exists()) {
                return;
            }

            $settings = $request->user()->searchSettings()->first();

            if ($settings?->agent === null) {
                throw ValidationException::withMessages([
                    'search' => 'Choose a coding agent in Settings before running a search.',
                ]);
            }

            $sources = JobSource::query()
                ->where('enabled', true)
                ->where(fn ($query) => $query->global()->orWhere('job_type_id', $type->id))
                ->orderByRaw('job_type_id IS NULL')
                ->orderBy('id')
                ->get(['id', 'name', 'url', 'search_url'])
                ->unique(fn (JobSource $source) => $source->search_url ?? $source->url)
                ->values()
                ->toArray();

            $discovery = config('search.discovery_url');
            if ($type->allow_other_websites && $discovery) {
                $sources[] = [
                    'id' => null,
                    'name' => 'Web search',
                    'url' => str_replace('{query}', rawurlencode($type->name.' jobs'), $discovery),
                    'search_url' => null,
                ];
            }

            if ($sources === []) {
                throw ValidationException::withMessages([
                    'search' => 'Enable a job source before running this search.',
                ]);
            }

            $run = $type->searchRuns()->create([
                'user_id' => $request->user()->id,
                'agent' => $settings->agent,
                'max_results' => $settings->max_results,
                'profile' => $type->only(['name', 'criteria', 'location_rules', 'exclusions', 'allow_other_websites']),
                'sources' => $sources,
            ]);

            Bus::dispatch(new RunJobSearch($run->id));
        }, attempts: 3);

        return to_route('home');
    }
}
