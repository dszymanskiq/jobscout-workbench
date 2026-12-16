<?php

namespace App\Http\Requests;

use App\Enums\JobOfferReviewStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterJobOffersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'job_type' => ['nullable', 'integer', 'min:1'],
            'application' => ['nullable', Rule::in(['sent', 'unsent'])],
            'review_status' => ['nullable', Rule::enum(JobOfferReviewStatus::class)],
            'sort' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
