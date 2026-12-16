<?php

namespace App\Http\Resources;

use App\Models\JobSearchRun;
use App\Models\JobType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobType */
class JobTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'criteria' => $this->whenHas('criteria'),
            'location_rules' => $this->whenHas('location_rules'),
            'exclusions' => $this->whenHas('exclusions'),
            'allow_other_websites' => $this->whenHas('allow_other_websites'),
            'deleted_at' => $this->whenHas('deleted_at', fn () => $this->deleted_at?->toJSON()),
            'sources_count' => $this->whenCounted('sources'),
            'sources' => $this->whenLoaded('sources', fn () => JobSourceResource::collection($this->sources)->resolve($request)),
            'allTime' => $this->whenCounted('offers'),
            'today' => $this->whenCounted('today'),
            'activeRun' => $this->whenLoaded('activeRun', fn (JobSearchRun $run) => $run->status),
            'activeRunUrl' => $this->whenLoaded('activeRun', fn (JobSearchRun $run) => $this->runUrl($run, $request)),
            'lastSearch' => $this->whenLoaded('lastFinishedRun', fn (JobSearchRun $run) => [
                'count' => $run->offers_count,
                'url' => $this->runUrl($run, $request),
                'agent' => $run->agent->name,
                'status' => $run->status,
                'reason' => $run->finish_reason,
                'finishedAt' => $run->finished_at->toIso8601String(),
            ]),
        ];
    }

    private function runUrl(JobSearchRun $run, Request $request): ?string
    {
        return $request->user()->can('view', $run)
            ? route('job-search-runs.show', $run, absolute: false)
            : null;
    }
}
