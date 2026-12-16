<?php

namespace App\Http\Resources;

use App\Models\JobSearchRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardJobTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $active = $this->activeRun;
        $finished = $this->lastFinishedRun;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'deleted' => $this->resource->trashed(),
            'allTime' => $this->offers_count,
            'today' => $this->today_count,
            'activeRun' => $active?->status,
            'activeRunUrl' => $active && $request->user()->can('view', $active)
                ? route('job-search-runs.show', $active, absolute: false)
                : null,
            'lastSearch' => $finished ? $this->finishedRun($finished, $request) : null,
        ];
    }

    private function finishedRun(JobSearchRun $run, Request $request): array
    {
        return [
            'count' => $run->offers_count,
            'url' => $request->user()->can('view', $run)
                ? route('job-search-runs.show', $run, absolute: false)
                : null,
            'agent' => $run->agent->name,
            'status' => $run->status,
            'reason' => $run->finish_reason,
            'finishedAt' => $run->finished_at->toIso8601String(),
        ];
    }
}
