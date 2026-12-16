<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobTypeResource;
use App\Models\JobType;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $timezone = config('search.reporting_timezone');
        $today = Date::today($timezone);

        $jobTypes = JobType::withTrashed()
            ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereHas('searchRuns'))
            ->inDisplayOrder()
            ->select('id', 'name', 'deleted_at')
            ->with(['activeRun', 'lastFinishedRun' => fn ($query) => $query->withCount('offers')])
            ->withCount(['offers', 'offers as today_count' => fn ($query) => $query
                ->where('admitted_at', '>=', $today->copy()->utc())
                ->where('admitted_at', '<', $today->copy()->addDay()->utc())])
            ->get();

        return Inertia::render('Home', [
            'jobTypes' => JobTypeResource::collection($jobTypes)->resolve(),
            'reportingTimezone' => $timezone,
        ]);
    }
}
