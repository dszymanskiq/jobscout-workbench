<?php

namespace App\Http\Controllers;

use App\Http\Resources\JobTypeResource;
use App\Models\JobType;
use App\Services\QueueWorkerStatus;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(QueueWorkerStatus $worker): Response
    {
        $jobTypes = JobType::withTrashed()
            ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereHas('searchRuns'))
            ->inDisplayOrder()
            ->select('id', 'name', 'deleted_at')
            ->with(['activeRun', 'lastFinishedRun' => fn ($query) => $query->withCount('offers')])
            ->withCount(['offers', 'offers as today_count' => fn ($query) => $query->admittedToday()])
            ->get();

        return Inertia::render('Home', [
            'jobTypes' => JobTypeResource::collection($jobTypes)->resolve(),
            'queueWorkerOnline' => fn () => $worker->online(),
        ]);
    }
}
