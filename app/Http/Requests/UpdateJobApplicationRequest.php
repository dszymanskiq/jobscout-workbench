<?php

namespace App\Http\Requests;

use App\Enums\JobOfferStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'sent' => ['required', 'boolean'],
            'status' => ['exclude_unless:sent,false', 'nullable', Rule::enum(JobOfferStatus::class)->except(JobOfferStatus::Applied)],
            'proposed_rate' => ['exclude_unless:sent,true', 'nullable', 'string', 'max:255'],
            'notes' => ['exclude_unless:sent,true', 'nullable', 'string', 'max:4000'],
        ];
    }
}
