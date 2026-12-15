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
            'criteria' => ['nullable', 'string', 'max:10000'],
            'inclusion_examples' => ['nullable', 'string', 'max:10000'],
            'exclusions' => ['sometimes', 'array', 'list'],
            'exclusions.*' => ['array:type,text,max_days'],
            'exclusions.*.type' => ['required', 'in:custom,onsite_days'],
            'exclusions.*.text' => ['exclude_unless:exclusions.*.type,custom', 'required', 'string', 'max:10000'],
            'exclusions.*.max_days' => ['exclude_unless:exclusions.*.type,onsite_days', 'required', 'integer:strict', 'between:0,7'],
            'location_rules' => ['nullable', 'string', 'max:10000'],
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
            'exclusions.*.type' => 'exclusion rule',
            'exclusions.*.text' => 'exclusion description',
            'exclusions.*.max_days' => 'maximum on-site days',
            'sources.*.name' => 'source name',
            'sources.*.url' => 'source URL',
        ];
    }
}
