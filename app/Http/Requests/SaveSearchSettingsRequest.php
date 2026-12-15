<?php

namespace App\Http\Requests;

use App\Enums\CodingAgent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSearchSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'agent' => ['required', Rule::enum(CodingAgent::class)],
            'agent_profile' => [
                Rule::prohibitedIf($this->input('agent') === CodingAgent::OpenCode->value),
                'nullable', 'string', 'max:128', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_.-]*\z/',
            ],
            'agent_model' => ['nullable', 'string', 'max:255'],
            'max_results' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'search_languages' => ['nullable', 'string', 'max:1000'],
            'contract_preferences' => ['nullable', 'string', 'max:1000'],
            'candidate_facts' => ['nullable', 'string', 'max:12000'],
            'letter_style' => ['nullable', 'string', 'max:2000'],
            'candidate_name' => ['nullable', 'string', 'max:255'],
            'candidate_contact' => ['nullable', 'string', 'max:1000'],
            'letter_branding' => ['nullable', 'string', 'max:255'],
        ];
    }
}
