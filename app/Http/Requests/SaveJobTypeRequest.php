<?php

namespace App\Http\Requests;

use App\Enums\JobTypeKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveJobTypeRequest extends FormRequest
{
    public function rules(): array
    {
        $jobType = $this->route('jobType');

        return [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::enum(JobTypeKind::class)],
            'criteria' => ['nullable', 'string', 'max:10000'],
            'inclusion_examples' => ['nullable', 'string', 'max:10000'],
            'exclusion_examples' => ['nullable', 'string', 'max:10000'],
            'location_rules' => ['nullable', 'string', 'max:10000'],
            'language_preferences' => ['nullable', 'string', 'max:10000'],
            'contract_preferences' => ['nullable', 'string', 'max:10000'],
            'verification_notes' => ['nullable', 'string', 'max:10000'],
            'allow_other_websites' => ['sometimes', 'boolean'],
            'sources' => ['sometimes', 'array', 'list'],
            'sources.*' => ['array:id,name,url,enabled'],
            'sources.*.id' => [
                'nullable', 'integer', 'distinct', Rule::prohibitedIf($jobType === null),
                Rule::exists('job_sources', 'id')->where('job_type_id', $jobType?->getKey()),
            ],
            'sources.*.name' => ['required', 'string', 'max:255'],
            'sources.*.url' => ['required', 'url:http,https', 'max:2048', 'distinct'],
            'sources.*.enabled' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'kind' => 'result type',
            'sources.*.name' => 'source name',
            'sources.*.url' => 'source URL',
        ];
    }
}
