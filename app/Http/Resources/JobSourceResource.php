<?php

namespace App\Http\Resources;

use App\Models\JobSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobSource */
class JobSourceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'search_url' => $this->whenHas('search_url'),
            'search_instructions' => $this->whenHas('search_instructions'),
            'enabled' => $this->whenHas('enabled'),
        ];
    }
}
