<?php

namespace App\Http\Requests;

use App\Models\CoverLetter;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCoverLetterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $body = $this->input('cover_letter_body', $this->input('body'));
        if (is_string($body)) {
            $this->merge(['cover_letter_body' => CoverLetter::plainText($body)]);
        }
    }

    public function rules(): array
    {
        return [
            'revision_id' => ['required', 'integer', 'min:1'],
            'cover_letter_body' => ['required', 'string', 'max:'.$this->route('jobOffer')->coverLetterMaxLength()],
        ];
    }

    public function attributes(): array
    {
        return ['cover_letter_body' => 'cover letter'];
    }
}
