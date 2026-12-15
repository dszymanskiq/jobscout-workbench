<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobTypeResource;
use App\Models\JobType;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $jobTypes = JobType::query()->inDisplayOrder()->get(['id', 'name']);

        return Inertia::render('Home', [
            'appName' => config('app.name'),
            'jobTypes' => JobTypeResource::collection($jobTypes)->resolve(),
        ]);
    }
}
