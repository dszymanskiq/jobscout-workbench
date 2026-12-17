<?php

namespace App\Http\Resources;

use App\Models\SearchSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SearchSettings */
class SearchSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'agent' => $this->agent?->value,
            'agent_model' => $this->agent_model,
            'max_results' => $this->max_results,
        ];
    }
}
