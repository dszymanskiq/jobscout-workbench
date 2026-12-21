<?php

namespace App\Http\Requests;

use App\Support\PostingLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateCoverLetterRequest extends FormRequest
{
    public function rules(): array
    {
        $languages = array_keys(PostingLanguage::names());

        return [
            'version' => ['nullable', 'uuid'],
            'cover_letter_language' => ['nullable', 'string', Rule::in($languages)],
            'posting_language' => [
                Rule::requiredIf($this->route('jobOffer')->coverLetterLanguage() === null && ! $this->filled('cover_letter_language')),
                'nullable', 'string', Rule::in($languages),
            ],
        ];
    }
}
