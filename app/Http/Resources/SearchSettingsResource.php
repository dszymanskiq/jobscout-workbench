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
            'agent_profile' => $this->agent_profile,
            'agent_model' => $this->agent_model,
            'max_results' => $this->max_results,
            'search_languages' => $this->search_languages,
            'contract_preferences' => $this->contract_preferences,
            'candidate_facts' => $this->candidate_facts,
            'letter_style' => $this->letter_style,
            'candidate_name' => $this->candidate_name,
            'candidate_contact' => $this->candidate_contact,
            'letter_branding' => $this->letter_branding,
        ];
    }
}
