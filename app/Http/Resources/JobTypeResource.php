<?php

namespace App\Http\Resources;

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
        ];
    }
}
