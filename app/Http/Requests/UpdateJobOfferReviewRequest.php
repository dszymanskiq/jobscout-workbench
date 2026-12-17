<?php

namespace App\Http\Requests;

use App\Enums\JobOfferReviewStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobOfferReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'review_status' => ['required', Rule::enum(JobOfferReviewStatus::class)],
        ];
    }
}
