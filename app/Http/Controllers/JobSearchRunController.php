<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobOfferResource;
use App\Http\Resources\JobSearchRunResource;
use App\Jobs\RunJobSearch;
use App\Models\JobSearchRun;
use App\Models\JobSource;
use App\Models\JobType;
use App\Services\QueueWorkerStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class JobSearchRunController extends Controller
{
    public function show(JobSearchRun $jobSearchRun, QueueWorkerStatus $worker): Response
    {
        $jobSearchRun->loadCount('offers');

        return Inertia::render('job-search-runs/Show', [
            'run' => JobSearchRunResource::make($jobSearchRun)->resolve(),
            'queueWorkerOnline' => fn () => $worker->online(),
            'offers' => fn () => JobOfferResource::collection(
                $jobSearchRun->offers()->with('latestApplicationEvent')->orderBy('id')->paginate(15),
            ),
        ]);
    }

    public function store(Request $request, JobType $jobType, QueueWorkerStatus $worker): RedirectResponse
    {
        DB::transaction(function () use ($request, $jobType, $worker): void {
            $type = JobType::lockForUpdate()->findOrFail($jobType->id);

            if ($type->searchRuns()->active()->exists()) {
                return;
            }

            $settings = $request->user()->searchSettings()->first();

            if ($settings?->agent === null) {
                throw ValidationException::withMessages([
                    'search' => 'Choose a coding agent in Settings before running a search.',
                ]);
            }

            $deferred = DB::table('job_type_deferred_sources')->where('job_type_id', $type->id)
                ->pluck('starting_url', 'job_source_id');
            $sources = JobSource::where('enabled', true)
                ->where(fn ($query) => $query->global()->orWhere('job_type_id', $type->id))
                ->orderByRaw('job_type_id IS NOT NULL')
                ->orderBy('id')
                ->get(['id', 'name', 'url', 'search_url'])
                ->unique(fn (JobSource $source) => $source->search_url ?? $source->url)
                ->sortBy(fn (JobSource $source) => $deferred->get($source->id) === ($source->search_url ?? $source->url))
                ->values()
                ->toArray();

            if ($sources === []) {
                throw ValidationException::withMessages([
                    'search' => 'Enable a job source before running this search.',
                ]);
            }

            if (($error = $worker->errorFor($settings->agent)) !== null) {
                throw ValidationException::withMessages(['search' => $error]);
            }

            $run = $type->searchRuns()->create([
                'user_id' => $request->user()->id,
                'agent' => $settings->agent,
                'agent_model' => $settings->agent_model,
                'max_results' => $settings->max_results,
                'profile' => $type->only(['name', 'criteria', 'location_rules', 'exclusions', 'allow_other_websites']),
                'sources' => $sources,
            ]);

            RunJobSearch::dispatch($run->id);
        }, attempts: 3);

        return to_route('home');
    }
}
