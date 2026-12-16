<?php

namespace App\Http\Resources;

use App\Models\JobSearchRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardJobTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'deleted' => $this->resource->trashed(),
            'allTime' => $this->offers_count,
            'today' => $this->today_count,
            'activeRun' => $this->activeRun?->status,
            'lastSearch' => $this->lastFinishedRun ? $this->finishedRun($this->lastFinishedRun) : null,
        ];
    }

    private function finishedRun(JobSearchRun $run): array
    {
        return [
            'count' => $run->offers_count,
            'agent' => $run->agent->name,
            'status' => $run->status,
            'reason' => $run->finish_reason,
            'finishedAt' => $run->finished_at->toIso8601String(),
        ];
    }
}
