<?php

namespace App\Models;

use App\Enums\CodingAgent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'agent', 'agent_profile', 'agent_model', 'max_results', 'search_languages', 'contract_preferences',
    'candidate_facts', 'letter_style', 'candidate_name', 'candidate_contact', 'letter_branding',
])]
#[Hidden(['candidate_facts', 'letter_style', 'candidate_name', 'candidate_contact', 'letter_branding'])]
class SearchSettings extends Model
{
    protected $attributes = [
        'agent_profile' => null,
        'agent_model' => null,
        'max_results' => 10,
        'search_languages' => null,
        'contract_preferences' => null,
        'candidate_facts' => null,
        'letter_style' => null,
        'candidate_name' => null,
        'candidate_contact' => null,
        'letter_branding' => null,
    ];

    protected function casts(): array
    {
        return [
            'agent' => CodingAgent::class,
            'max_results' => 'integer',
            'candidate_facts' => 'encrypted',
            'letter_style' => 'encrypted',
            'candidate_name' => 'encrypted',
            'candidate_contact' => 'encrypted',
            'letter_branding' => 'encrypted',
        ];
    }
}
