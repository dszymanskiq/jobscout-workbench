<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveJobSourceRequest;
use App\Http\Resources\JobSourceResource;
use App\Models\JobSource;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class JobSourceController extends Controller
{
    public function index(): Response
    {
        $jobSources = JobSource::query()->global()->orderBy('name')->orderBy('id')->get();

        return Inertia::render('job-sources/Index', [
            'jobSources' => JobSourceResource::collection($jobSources)->resolve(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('job-sources/Form', ['jobSource' => null]);
    }

    public function store(SaveJobSourceRequest $request): RedirectResponse
    {
        JobSource::query()->create($request->validated());

        Inertia::flash('status', 'Job source added.');

        return to_route('job-sources.index');
    }

    public function edit(JobSource $jobSource): Response
    {
        return Inertia::render('job-sources/Form', [
            'jobSource' => JobSourceResource::make($jobSource)->resolve(),
        ]);
    }

    public function update(SaveJobSourceRequest $request, JobSource $jobSource): RedirectResponse
    {
        $jobSource->update($request->validated());

        Inertia::flash('status', 'Job source updated.');

        return to_route('job-sources.index');
    }
}
