<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveJobSiteRequest;
use App\Http\Resources\JobSourceResource;
use App\Models\JobSource;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class JobSiteController extends Controller
{
    public function index(): Response
    {
        $jobSites = JobSource::query()->global()->orderBy('name')->orderBy('id')->get();

        return Inertia::render('job-sites/Index', [
            'jobSites' => JobSourceResource::collection($jobSites)->resolve(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('job-sites/Form', ['jobSite' => null]);
    }

    public function store(SaveJobSiteRequest $request): RedirectResponse
    {
        JobSource::query()->create($request->validated());

        Inertia::flash('status', 'Job site added.');

        return to_route('job-sites.index');
    }

    public function edit(JobSource $jobSite): Response
    {
        return Inertia::render('job-sites/Form', [
            'jobSite' => JobSourceResource::make($jobSite)->resolve(),
        ]);
    }

    public function update(SaveJobSiteRequest $request, JobSource $jobSite): RedirectResponse
    {
        $jobSite->update($request->validated());

        Inertia::flash('status', 'Job site updated.');

        return to_route('job-sites.index');
    }
}
