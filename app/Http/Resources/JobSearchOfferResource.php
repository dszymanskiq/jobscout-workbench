<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobSearchOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'employer' => $this->employer,
            'url' => $this->listing_url,
            'source' => $this->evidence['job_source'] ?? null,
            'fit' => $this->evidence['fit'] ?? null,
            'description' => $this->evidence['description'] ?? null,
            'location' => $this->evidence['location'] ?? [],
            'employmentType' => $this->evidence['employment_type'] ?? null,
            'salary' => $this->evidence['salary'] ?? null,
            'deadline' => $this->evidence['deadline'] ?? null,
            'admittedAt' => $this->admitted_at->toIso8601String(),
            'application' => $this->evidence['application'] ?? null,
        ];
    }
}
