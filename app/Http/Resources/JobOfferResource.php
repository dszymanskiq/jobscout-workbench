<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jobType' => $this->whenLoaded('jobType', fn ($type) => $type->only(['id', 'name'])),
            'searchRunId' => $this->job_search_run_id,
            'title' => $this->title,
            'employer' => $this->employer,
            'url' => $this->listing_url,
            'source' => $this->evidence['job_source'] ?? null,
            'fit' => $this->evidence['fit'] ?? null,
            'description' => $this->evidence['description'] ?? null,
            'followUp' => $this->evidence['follow_up'] ?? null,
            'location' => $this->evidence['location'] ?? [],
            'employmentType' => $this->evidence['employment_type'] ?? null,
            'salary' => $this->evidence['salary'] ?? null,
            'deadline' => $this->evidence['deadline'] ?? null,
            'published' => $this->evidence['published'] ?? null,
            'admittedAt' => $this->admitted_at->toIso8601String(),
            'application' => $this->evidence['application'] ?? null,
            'sentAt' => $this->whenLoaded('latestApplicationEvent', fn ($event) => $event->sent ? $event->created_at->toIso8601String() : null),
            'coverLetterRevisionId' => $this->whenLoaded('savedCoverLetter', fn ($letter) => $letter->id),
            'coverLetter' => $this->when($this->relationLoaded('latestCoverLetter'), fn () => [
                'status' => $this->latestCoverLetter?->status,
                'error' => $this->latestCoverLetter?->error,
                'unaided' => $this->requiresUnaidedCoverLetter(),
            ]),
        ];
    }
}
