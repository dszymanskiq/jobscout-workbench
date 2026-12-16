<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateCoverLetterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'version' => ['nullable', 'uuid'],
            'posting_language' => [
                Rule::requiredIf($this->route('jobOffer')->postingLanguage() === null),
                'nullable', 'string', 'max:80',
            ],
        ];
    }
}
