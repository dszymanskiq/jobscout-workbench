<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobSearchRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'agent' => $this->agent->name,
            'status' => $this->status,
            'reason' => $this->finish_reason,
            'cap' => $this->max_results,
            'offerCount' => $this->offers_count,
            'queuedAt' => $this->created_at->toIso8601String(),
            'startedAt' => $this->started_at?->toIso8601String(),
            'finishedAt' => $this->finished_at?->toIso8601String(),
            'profile' => [
                'name' => $this->profile['name'],
                'criteria' => $this->profile['criteria'] ?? null,
                'locations' => $this->profile['location_rules'] ?? null,
                'exclusions' => $this->profile['exclusions'] ?? [],
                'allowOtherWebsites' => $this->profile['allow_other_websites'] ?? false,
            ],
            'coverage' => $this->coverage ?? array_map(fn (array $source) => [
                'name' => $source['name'],
                'url' => $source['search_url'] ?? $source['url'],
                'status' => 'pending',
                'pages' => 0,
                'reviewed' => 0,
                'admitted' => 0,
                'duplicates' => 0,
                'unverified' => 0,
                'notes' => [],
            ], $this->sources),
        ];
    }
}
