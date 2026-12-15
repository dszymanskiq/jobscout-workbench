<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveJobTypeRequest extends FormRequest
{
    public function rules(): array
    {
        $jobType = $this->route('jobType');

        return [
            'name' => ['required', 'string', 'max:255'],
            'criteria' => ['nullable', 'string', 'max:25000'],
            'requirements' => ['nullable', 'string', 'max:10000'],
            'preferences' => ['nullable', 'string', 'max:10000'],
            'inclusion_examples' => ['nullable', 'string', 'max:10000'],
            'exclusions' => ['sometimes', 'array', 'list'],
            'exclusions.*' => ['required', 'string', 'max:10000'],
            'location_rules' => ['nullable', 'string', 'max:10000'],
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
            'criteria' => 'search notes',
            'requirements' => 'must-haves',
            'preferences' => 'nice-to-haves',
            'exclusions.*' => 'exclusion rule',
            'sources.*.name' => 'source name',
            'sources.*.url' => 'source URL',
        ];
    }
}
